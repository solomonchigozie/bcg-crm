<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\OrderNotificationSetting;
use App\Notifications\NewOrderNotification;
use Illuminate\Support\Facades\Notification;

class OrderService
{
    public function __construct(
        protected OrderAssignmentService $orderAssignmentService,
        protected OrderInventoryService $orderInventoryService,
    ) {}

    /**
     * Create an order from an offer.
     *
     * The offer is always loaded from the database.
     * Client-submitted prices, gifts and quantities are never trusted.
     */
    public function create(array $data): Order
    {
        return DB::transaction(function () use ($data) {
            /*
             * Idempotency protection.
             *
             * If the sales page retries the same request, return
             * the already-created order instead of creating another one.
             */
            if (! empty($data['idempotency_key'])) {
                $existingOrder = Order::where(
                    'idempotency_key',
                    $data['idempotency_key']
                )->first();

                if ($existingOrder) {
                    return $existingOrder->load([
                        'customer',
                        'offer',
                        'items.product',
                        'statusHistory',
                    ]);
                }
            }

            /*
             * Always retrieve the offer from our database.
             */
            $offer = Offer::query()
                ->with([
                    'paidItems.product',
                    'giftItems.product',
                ])
                ->whereKey($data['offer_id'])
                ->where('is_active', true)
                ->first();

            if (! $offer) {
                throw ValidationException::withMessages([
                    'offer_id' => 'The selected offer is not available.',
                ]);
            }

            if ($offer->paidItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'offer_id' => 'This offer has no paid products configured.',
                ]);
            }

            /*
             * Check inventory before creating anything.
             *
             * We check the combined quantity required for each product
             * because the same product can appear as both a paid item
             * and a gift.
             */
            $requiredQuantities = [];

            foreach ($offer->items as $item) {
                $productId = $item->product_id;

                $requiredQuantities[$productId] =
                    ($requiredQuantities[$productId] ?? 0) + $item->quantity;
            }

            // foreach ($requiredQuantities as $productId => $quantity) {
            //     $product = $offer->items
            //         ->firstWhere('product_id', $productId)
            //         ->product;

            //     if (! $product) {
            //         throw ValidationException::withMessages([
            //             'offer_id' => 'One of the products in this offer is no longer available.',
            //         ]);
            //     }

            //     if ($product->stock_quantity < $quantity) {
            //         throw ValidationException::withMessages([
            //             'offer_id' => "Insufficient stock for {$product->name}.",
            //         ]);
            //     }
            // }

            /*
             * Find or create customer by normalized phone number.
             */
            $phone = $this->normalizePhone($data['customer']['phone']);

            $internationalPhone = str_starts_with($phone, '0')
                ? '234' . substr($phone, 1)
                : $phone;

            $customer = Customer::whereIn('phone', [
                $phone,
                $internationalPhone,
            ])->first();

            if ($customer) {
                $customer->update([
                    'name' => $data['customer']['name'],
                    'email' => $data['customer']['email'] ?? $customer->email,
                    'address' => $data['customer']['address'] ?? $customer->address,
                    'city' => $data['customer']['city'] ?? $customer->city,
                    'state' => $data['customer']['state'] ?? $customer->state,
                    'landmark' => $data['customer']['landmark'] ?? $customer->landmark,
                ]);
            } else {
                $customer = Customer::create([
                    'name' => $data['customer']['name'],
                    'phone' => $phone,
                    'email' => $data['customer']['email'] ?? null,
                    'address' => $data['customer']['address'] ?? null,
                    'city' => $data['customer']['city'] ?? null,
                    'state' => $data['customer']['state'] ?? null,
                    'landmark' => $data['customer']['landmark'] ?? null,
                ]);
            }

            /*
             * Generate a unique order number.
             */
            $orderNumber = $this->generateOrderNumber();

            /*
             * The CRM's offer price is authoritative.
             */
            $totalAmount = (float) $offer->selling_price;

            $order = Order::create([
                'order_number' => $orderNumber,

                'customer_id' => $customer->id,
                'offer_id' => $offer->id,
                'offer_name' => $offer->name,

                'status' => OrderStatus::NEW->value,

                'subtotal' => $totalAmount,
                'discount_amount' => (float) $offer->discount,
                'delivery_fee' => 0,
                'total_amount' => $totalAmount,

                'payment_method' => 'pay_on_delivery',
                'payment_status' => 'unpaid',

                'source' => $data['source'] ?? null,

                'utm_source' => $data['utm_source'] ?? null,
                'utm_medium' => $data['utm_medium'] ?? null,
                'utm_campaign' => $data['utm_campaign'] ?? null,
                'utm_content' => $data['utm_content'] ?? null,
                'utm_term' => $data['utm_term'] ?? null,

                'fbclid' => $data['fbclid'] ?? null,
                'landing_page_url' => $data['landing_page_url'] ?? null,

                'notes' => $data['notes'] ?? null,

                'idempotency_key' => $data['idempotency_key'] ?? null,

                'whatsapp_number' => $data['whatsapp_number'] ?? null,
                'other_notes' => $data['other_notes'] ?? null,
            ]);

            /*
             * Expand every offer item into an order item.
             *
             * Gifts always have a zero price.
             *
             * The offer's total selling price remains the authoritative
             * order revenue amount.
             */
            foreach ($offer->items as $offerItem) {
                $product = $offerItem->product;

                $isGift = $offerItem->item_type === 'gift';

                $order->items()->create([
                    'product_id' => $product->id,
                    'item_type' => $offerItem->item_type,

                    'product_name' => $product->name,
                    'sku' => $product->sku,

                    'quantity' => $offerItem->quantity,

                    'unit_price' => $isGift
                        ? 0
                        : $this->calculatePaidItemUnitPrice(
                            $offer,
                            $offerItem
                        ),

                    'total_price' => $isGift
                        ? 0
                        : $this->calculatePaidItemTotal(
                            $offer,
                            $offerItem
                        ),
                ]);
            }

            /*
            * Initial order status history.
            *
            * API orders and manually-created CRM orders use different
            * descriptions, while sharing the same order creation workflow.
            */
            $order->statusHistory()->create([
                'status' => OrderStatus::NEW->value,
                'note' => ! empty($data['manual_created_by'])
                    ? 'Order created manually by ' . ($data['manual_created_by_name'] ?? 'CRM user') . '.'
                    : 'Order created through the public order API.',
                'changed_by' => $data['manual_created_by'] ?? null,
            ]);

            /*
            * Automatically assign the order to a Sales Rep / Closer
            * when automatic assignment is enabled.
            *
            * If assignment mode is manual, or there are no eligible
            * users, the order remains unassigned.
            */
            $this->orderAssignmentService->assignAutomatically($order);

            /*
             * Update customer activity.
             */
            $customer->update([
                'last_order_at' => now(),
            ]);

            $notificationSettings = OrderNotificationSetting::current();

            if (
                $notificationSettings->enabled
                && ! empty($notificationSettings->recipient_emails)
            ) {
                Notification::route(
                    'mail',
                    $notificationSettings->recipient_emails
                )->notify(
                    new NewOrderNotification($order)
                );
            }

            return $order->load([
                'customer',
                'offer',
                'items.product',
                'statusHistory',
                'assignedTo',
                'salesAssignedBy',
            ]);
        });
    }

    /**
     * Update an existing order without changing its workflow status
     * or delivery-agent assignment.
     */
    public function update(Order $order, array $data): Order
    {
        return DB::transaction(function () use ($order, $data) {

            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $status = $order->status instanceof OrderStatus
                ? $order->status
                : OrderStatus::tryFrom((string) $order->status);

            $editableStatuses = [
                OrderStatus::NEW,
                OrderStatus::PENDING_CONFIRMATION,
                OrderStatus::NOT_PICKING_CALLS,
                OrderStatus::SWITCHED_OFF,
                OrderStatus::RESCHEDULED,
                OrderStatus::CONFIRMED,
                OrderStatus::PROCESSING,
                OrderStatus::ASSIGNED,
                OrderStatus::OUT_FOR_DELIVERY,
                OrderStatus::DELIVERED_NOT_REMITTED,
            ];

            if (! $status || ! in_array($status, $editableStatuses, true)) {
                throw new \RuntimeException(
                    'This order can no longer be edited.'
                );
            }

            /*
         * Retrieve the selected offer from the database.
         */
            $offer = Offer::query()
                ->with([
                    'paidItems.product',
                    'giftItems.product',
                ])
                ->whereKey($data['offer_id'])
                ->where('is_active', true)
                ->first();

            if (! $offer || $offer->paidItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'offer_id' => 'The selected offer is not available.',
                ]);
            }

            /*
         * Validate offer products.
         */
            foreach ($offer->items as $offerItem) {
                if (! $offerItem->product) {
                    throw ValidationException::withMessages([
                        'offer_id' => 'A product in this offer is no longer available.',
                    ]);
                }
            }

            /*
         * Find or create the customer using the same phone
         * normalization used during order creation.
         */
            $phone = $this->normalizePhone(
                $data['customer']['phone']
            );

            $internationalPhone = str_starts_with($phone, '0')
                ? '234' . substr($phone, 1)
                : $phone;

            $customer = Customer::whereIn('phone', [
                $phone,
                $internationalPhone,
            ])->first();

            $customerData = [
                'name' => $data['customer']['name'],
                'email' => $data['customer']['email'] ?? null,
                'address' => $data['customer']['address'] ?? null,
                'city' => $data['customer']['city'] ?? null,
                'state' => $data['customer']['state'] ?? null,
                'landmark' => $data['customer']['landmark'] ?? null,
            ];

            if ($customer) {
                $customer->update($customerData);
            } else {
                $customer = Customer::create([
                    ...$customerData,
                    'phone' => $phone,
                ]);
            }

            /*
         * Replace the order items using the selected offer.
         * The offer determines quantities, gifts and prices.
         */
            $order->items()->delete();

            foreach ($offer->items as $offerItem) {
                $product = $offerItem->product;
                $isGift = $offerItem->item_type === 'gift';

                $order->items()->create([
                    'product_id' => $product->id,
                    'item_type' => $offerItem->item_type,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => $offerItem->quantity,

                    'unit_price' => $isGift
                        ? 0
                        : $this->calculatePaidItemUnitPrice(
                            $offer,
                            $offerItem
                        ),

                    'total_price' => $isGift
                        ? 0
                        : $this->calculatePaidItemTotal(
                            $offer,
                            $offerItem
                        ),
                ]);
            }

            /*
         * Update only the fields permitted on the edit form.
         *
         * Delivery fee, expenses, status and delivery-agent
         * assignment are deliberately excluded.
         */
            $order->customer_id = $customer->id;
            $order->offer_id = $offer->id;
            $order->offer_name = $offer->name;

            $order->subtotal = (float) $offer->selling_price;
            $order->discount_amount = (float) $offer->discount;

            $order->total_amount =
                (float) $offer->selling_price
                + (float) $order->delivery_fee;

            $order->source = $data['source'] ?? null;
            $order->notes = $data['notes'] ?? null;
            $order->whatsapp_number = $data['whatsapp_number'] ?? null;
            $order->other_notes = $data['other_notes'] ?? null;

            $order->save();

            /*
         * Reconcile only if this order already has inventory
         * allocation history.
         */
            $hasAllocations = $order->inventoryAllocations()->exists();

            if ($hasAllocations) {
                $locationId = null;

                if ($order->delivery_agent_id) {
                    $order->load('deliveryAgent.location');

                    $location = $order->deliveryAgent?->location;

                    if (! $location || ! $location->is_active) {
                        throw new \RuntimeException(
                            'The assigned delivery agent does not have an active inventory location. The order was not updated.'
                        );
                    }

                    $locationId = (int) $location->id;
                }

                $this->orderInventoryService->reconcileForEdit(
                    $order,
                    $locationId
                );
            }

            return $order->fresh([
                'customer',
                'offer',
                'items.product',
                'statusHistory.user',
                'inventoryAllocations.product',
                'inventoryAllocations.location',
                'deliveryAgent.location',
                'assignedBy',
            ]);
        });
    }

    /**
     * Generate a human-friendly unique order number.
     */
    protected function generateOrderNumber(): string
    {
        do {
            $number = 'BS-' . now()->format('ymd') . '-' . strtoupper(
                Str::random(6)
            );
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }


    /**
     * Normalize Nigerian phone numbers into local format.
     * Example: +2348012345678 becomes 08012345678.
     */
    protected function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '234')) {
            return '0' . substr($phone, 3);
        }

        return $phone;
    }


    /**
     * Allocate the offer selling price across paid order items.
     *
     * For now, allocation is proportional to each product's cost.
     * The order total remains the authoritative revenue figure.
     */
    protected function calculatePaidItemUnitPrice(
        Offer $offer,
        $offerItem
    ): float {
        $paidItems = $offer->paidItems;

        $totalCost = $paidItems->sum(
            fn($item) => $item->product->cost_price * $item->quantity
        );

        if ($totalCost <= 0) {
            return 0;
        }

        $itemCost = $offerItem->product->cost_price;

        return round(
            ($offer->selling_price * $itemCost) / $totalCost,
            2
        );
    }

    protected function calculatePaidItemTotal(
        Offer $offer,
        $offerItem
    ): float {
        return round(
            $this->calculatePaidItemUnitPrice($offer, $offerItem)
                * $offerItem->quantity,
            2
        );
    }
}
