<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderImportService
{
    public function import(array $rows): array
    {
        $successful = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];
        $processedKeys = [];

        foreach ($rows as $index => $row) {
            // Excel row 1 contains headers.
            $rowNumber = $index + 2;

            try {
                $result = $this->importRow($row, $processedKeys);

                if ($result === 'skipped') {
                    $skipped++;
                } else {
                    $successful++;
                }
            } catch (\Throwable $e) {
                $failed++;

                $errors[] = [
                    'row' => $rowNumber,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return [
            'successful' => $successful,
            'skipped' => $skipped,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    private function importRow(
        array $row,
        array &$processedKeys
    ): string {
        /*
        |--------------------------------------------------------------------------
        | Read Excel columns
        |--------------------------------------------------------------------------
        */

        $offerId = $this->clean($row['Package'] ?? null);

        $name = $this->clean($row['Name'] ?? null);
        $phone = $this->clean($row['Phone'] ?? null);
        $whatsapp = $this->clean($row['WhatsApp'] ?? null);

        $email = $this->clean($row['Email'] ?? null);
        $address = $this->clean($row['Address'] ?? null);
        $city = $this->clean($row['City'] ?? null);
        $state = $this->clean($row['State'] ?? null);
        $landmark = $this->clean($row['Landmark'] ?? null);

        $notes = $this->clean($row['Notes'] ?? null);
        $orderDate = $this->parseHistoricalDate(
            $row['Date'] ?? null
        );

        $historicalOrderNumber = $this->clean(
            $row['Order #'] ?? null
        );

        $historicalStatus = $this->clean(
            $row['Order Status'] ?? null
        );

        /*
        |--------------------------------------------------------------------------
        | Validate offer
        |--------------------------------------------------------------------------
        |
        | We intentionally do NOT require the offer to be active.
        | Historical orders may belong to offers that are now inactive.
        |
        */

        if (! $offerId) {
            throw new \RuntimeException('Offer ID is missing.');
        }

        if (! is_numeric($offerId)) {
            throw new \RuntimeException(
                "Invalid offer ID: {$offerId}."
            );
        }

        $offer = Offer::query()
            ->with([
                'paidItems.product',
                'giftItems.product',
            ])
            ->find((int) $offerId);

        if (! $offer) {
            throw new \RuntimeException(
                "Offer ID {$offerId} does not exist."
            );
        }

        if ($offer->paidItems->isEmpty()) {
            throw new \RuntimeException(
                "Offer ID {$offerId} has no paid products configured."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validate customer
        |--------------------------------------------------------------------------
        */

        if (! $name) {
            throw new \RuntimeException(
                'Customer name is missing.'
            );
        }

        if (! $phone) {
            throw new \RuntimeException(
                'Customer phone is missing.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Create historical order
        |--------------------------------------------------------------------------
        |
        | IMPORTANT:
        |
        | We do NOT use OrderService here because importing historical
        | orders should NOT:
        |
        | - send new-order emails
        | - automatically assign sales reps
        | - reserve inventory
        | - trigger current-order workflows
        |
        */
        $importedStatus = $this->mapHistoricalStatus(
            $historicalStatus
        );

        $historicalImportKey = $historicalOrderNumber
            ? hash('sha256', 'order_number|' . $historicalOrderNumber)
            : hash('sha256', implode('|', [
                'fallback',
                $this->normalizePhone($phone),
                $offer->id,
                $whatsapp,
                strtolower(trim($name)),
                strtolower(trim($address ?? '')),
            ]));

        if (isset($processedKeys[$historicalImportKey])) {
            return 'skipped';
        }

        if (
            Order::query()
            ->where('historical_import_key', $historicalImportKey)
            ->exists()
        ) {
            return 'skipped';
        }

        $processedKeys[$historicalImportKey] = true;

        DB::transaction(function () use (
            $offer,
            $name,
            $phone,
            $whatsapp,
            $email,
            $address,
            $city,
            $state,
            $landmark,
            $notes,
            $importedStatus,
            $orderDate,
            $historicalImportKey
        ) {
            /*
            |--------------------------------------------------------------------------
            | Normalize phone
            |--------------------------------------------------------------------------
            */

            $normalizedPhone = $this->normalizePhone($phone);

            /*
            |--------------------------------------------------------------------------
            | Find or create customer
            |--------------------------------------------------------------------------
            */

            $customer = Customer::query()
                ->where('phone', $normalizedPhone)
                ->first();

            if ($customer) {
                $customer->update([
                    'name' => $name,
                    'email' => $email ?: $customer->email,
                    'address' => $address ?: $customer->address,
                    'city' => $city ?: $customer->city,
                    'state' => $state ?: $customer->state,
                    'landmark' => $landmark ?: $customer->landmark,
                ]);
            } else {
                $customer = Customer::create([
                    'name' => $name,
                    'phone' => $normalizedPhone,
                    'email' => $email,
                    'address' => $address,
                    'city' => $city,
                    'state' => $state,
                    'landmark' => $landmark,
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Generate order number
            |--------------------------------------------------------------------------
            */

            $orderNumber = $this->generateOrderNumber();

            /*
            |--------------------------------------------------------------------------
            | Offer selling price is authoritative
            |--------------------------------------------------------------------------
            */

            $totalAmount = (float) $offer->selling_price;

            /*
            |--------------------------------------------------------------------------
            | Create order
            |--------------------------------------------------------------------------
            */

            // $order = Order::create([
            //     'order_number' => $orderNumber,

            //     'customer_id' => $customer->id,
            //     'offer_id' => $offer->id,
            //     'offer_name' => $offer->name,

            //     'status' => $importedStatus,

            //     'subtotal' => $totalAmount,
            //     'discount_amount' => (float) $offer->discount,
            //     'delivery_fee' => 0,
            //     'total_amount' => $totalAmount,

            //     'payment_method' => 'pay_on_delivery',
            //     'payment_status' => 'unpaid',

            //     'notes' => $notes,

            //     'whatsapp_number' => $whatsapp,
            //     'other_notes' => null,

            //     'source' => 'historical_import',
            //     'created_at' => $orderDate ?? now(),
            //     'updated_at' => $orderDate ?? now(),
            // ]);
            $order = new Order();

            $order->order_number = $orderNumber;
            $order->customer_id = $customer->id;
            $order->offer_id = $offer->id;
            $order->offer_name = $offer->name;
            $order->status = $importedStatus;
            $order->subtotal = $totalAmount;
            $order->discount_amount = (float) $offer->discount;
            $order->delivery_fee = 0;
            $order->total_amount = $totalAmount;
            $order->payment_method = 'pay_on_delivery';
            $order->payment_status = 'unpaid';
            $order->notes = $notes;
            $order->whatsapp_number = $whatsapp;
            $order->other_notes = null;
            $order->source = 'historical_import';

            $order->created_at = $orderDate ?? now();
            $order->updated_at = $orderDate ?? now();
            $order->historical_import_key = $historicalImportKey;

            $order->save();

            /*
            |--------------------------------------------------------------------------
            | Create order items from the offer
            |--------------------------------------------------------------------------
            */

            foreach ($offer->items as $offerItem) {
                $product = $offerItem->product;

                if (! $product) {
                    throw new \RuntimeException(
                        "A product configured in offer ID {$offer->id} no longer exists."
                    );
                }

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
            |--------------------------------------------------------------------------
            | Initial status history
            |--------------------------------------------------------------------------
            */

            $order->statusHistory()->create([
                'status' => $importedStatus,
                'note' => 'Order imported from historical Excel data.',
                'changed_by' => null,
            ]);

            /*
            |--------------------------------------------------------------------------
            | Update customer activity
            |--------------------------------------------------------------------------
            */

            $customer->update([
                'last_order_at' => now(),
            ]);
        });

        return 'imported';
    }

    /*
    |--------------------------------------------------------------------------
    | Generate order number
    |--------------------------------------------------------------------------
    */

    protected function generateOrderNumber(): string
    {
        do {
            $number = 'BS-' . now()->format('ymd') . '-' . strtoupper(
                Str::random(6)
            );
        } while (
            Order::where('order_number', $number)->exists()
        );

        return $number;
    }

    /*
    |--------------------------------------------------------------------------
    | Normalize Nigerian phone number
    |--------------------------------------------------------------------------
    */

    protected function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9+]/', '', $phone);

        if (str_starts_with($phone, '+234')) {
            return '234' . substr($phone, 4);
        }

        if (str_starts_with($phone, '234')) {
            return $phone;
        }

        if (str_starts_with($phone, '0')) {
            return '234' . substr($phone, 1);
        }

        return $phone;
    }

    /*
    |--------------------------------------------------------------------------
    | Calculate paid item unit price
    |--------------------------------------------------------------------------
    */

    protected function calculatePaidItemUnitPrice(
        Offer $offer,
        $offerItem
    ): float {
        $paidItems = $offer->paidItems;

        $totalCost = $paidItems->sum(
            fn($item) =>
            $item->product->cost_price * $item->quantity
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

    /*
    |--------------------------------------------------------------------------
    | Calculate paid item total
    |--------------------------------------------------------------------------
    */

    protected function calculatePaidItemTotal(
        Offer $offer,
        $offerItem
    ): float {
        return round(
            $this->calculatePaidItemUnitPrice(
                $offer,
                $offerItem
            ) * $offerItem->quantity,
            2
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Clean Excel value
    |--------------------------------------------------------------------------
    */

    protected function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function mapHistoricalStatus(?string $status): string
    {
        if (! $status) {
            return OrderStatus::NEW->value;
        }

        $normalized = strtolower(
            trim(
                preg_replace(
                    '/\s+/',
                    ' ',
                    $status
                )
            )
        );

        return match ($normalized) {

            'new' =>
            OrderStatus::NEW->value,

            'pending confirmation',
            'pending',
            'awaiting confirmation' =>
            OrderStatus::PENDING_CONFIRMATION->value,

            'confirmed' =>
            OrderStatus::CONFIRMED->value,

            'processing' =>
            OrderStatus::PROCESSING->value,

            'assigned' =>
            OrderStatus::ASSIGNED->value,

            'out for delivery',
            'out_for_delivery',
            'out-for-delivery' =>
            OrderStatus::OUT_FOR_DELIVERY->value,

            'delivered' =>
            OrderStatus::DELIVERED->value,

            'delivered-not remitted',
            'delivered not remitted',
            'delivered_not_remitted' =>
            OrderStatus::DELIVERED_NOT_REMITTED->value,

            'failed delivery',
            'failed_delivery',
            'failed-delivery' =>
            OrderStatus::FAILED_DELIVERY->value,

            'returned' =>
            OrderStatus::RETURNED->value,

            'cancelled',
            'canceled',
            'declined' =>
            OrderStatus::CANCELLED->value,

            default =>
            throw new \RuntimeException(
                "Unknown historical order status: {$status}"
            ),
        };
    }
    protected function parseHistoricalDate(mixed $value): ?\Carbon\Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            if ($value instanceof \DateTimeInterface) {
                return \Carbon\Carbon::instance(
                    \DateTime::createFromInterface($value)
                );
            }

            return \Carbon\Carbon::parse(
                trim((string) $value)
            );
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                "Invalid historical order date: {$value}"
            );
        }
    }
}
