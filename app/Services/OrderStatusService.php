<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderInventoryAllocation;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderStatusService
{
    public function __construct(
        protected OrderInventoryService $inventory
    ) {}

    public function update(
        Order $order,
        OrderStatus $newStatus,
        ?string $note = null
    ): Order {
        return DB::transaction(function () use ($order, $newStatus, $note) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $currentStatus = $order->status instanceof OrderStatus
                ? $order->status
                : OrderStatus::tryFrom((string) $order->status);

            if (! $currentStatus) {
                throw new RuntimeException(
                    'The current order status is not recognized. Please correct it before changing the status.'
                );
            }

            if ($currentStatus === $newStatus) {
                return $order->fresh([
                    'customer',
                    'offer',
                    'items',
                    'statusHistory.user',
                    'inventoryAllocations.product',
                    'inventoryAllocations.location',
                ]);
            }

            if (! $currentStatus->canTransitionTo(
                $newStatus,
                hasDeliveryAgent: (bool) $order->delivery_agent_id,
            )) {
                throw new RuntimeException(sprintf(
                    'You cannot change an order from "%s" to "%s".',
                    $currentStatus->label(),
                    $newStatus->label(),
                ));
            }

            // Workflow transitions are restricted here as well as in the UI.
            // Assignment and inventory requirements are validated below.
            if ($newStatus === OrderStatus::ASSIGNED) {
                if (! $order->delivery_agent_id) {
                    throw new RuntimeException(
                        'Assign a delivery agent through the assignment workflow before setting this order to Assigned.'
                    );
                }

                $order->loadMissing('deliveryAgent.location');
                $agentLocationId = $order->deliveryAgent?->location?->id;

                if (! $agentLocationId || ! $order->deliveryAgent->location->is_active) {
                    throw new RuntimeException(
                        'The assigned delivery agent must have an active inventory location.'
                    );
                }

                $activeAllocations = OrderInventoryAllocation::query()
                    ->where('order_id', $order->id)
                    ->whereRaw('(reserved_quantity - consumed_quantity - released_quantity) > 0')
                    ->get();

                if ($activeAllocations->isEmpty()) {
                    throw new RuntimeException(
                        'This order has no active inventory reservation. Reserve stock before assigning it.'
                    );
                }

                foreach ($activeAllocations as $allocation) {
                    if ((int) $allocation->location_id !== (int) $agentLocationId) {
                        throw new RuntimeException(
                            'The order inventory has not been handed off to the assigned delivery agent.'
                        );
                    }
                }
            }

            if ($currentStatus === OrderStatus::RETURNED) {
                // A returned order must wait for an explicit delivery-agent
                // assignment before any inventory is reserved again.
                $order->delivery_agent_id = null;
                $order->assigned_at = null;
                $order->assigned_by = null;
            }

            if ($newStatus === OrderStatus::CONFIRMED) {
                $order->confirmed_at = now();
            }

            if ($newStatus === OrderStatus::OUT_FOR_DELIVERY) {
                if (! $order->delivery_agent_id) {
                    throw new RuntimeException(
                        'An order must have a delivery agent before it can go out for delivery.'
                    );
                }
                $order->out_for_delivery_at = now();
            }

            if ($newStatus === OrderStatus::CANCELLED) {
                $this->inventory->release($order);
            }

            if ($newStatus === OrderStatus::DELIVERED) {
                $this->inventory->consume($order);
                $order->delivered_at = now();

                // New deliveries enter remittance tracking. Existing orders
                // are grandfathered by the migration and are not backfilled.
                $order->remittance_status = $order->delivery_agent_id
                    ? 'pending'
                    : 'not_applicable';
                $order->remitted_amount = null;
                $order->remitted_at = null;
                $order->remitted_by = null;
            }

            if ($newStatus === OrderStatus::FAILED_DELIVERY) {
                $order->failed_at = now();
                $order->failed_delivery_at = now();
            }

            if ($newStatus === OrderStatus::RETURNED) {
                $this->inventory->returnFromDeliveryAgent($order);
                $order->returned_at = now();
            }

            $order->status = $newStatus->value;
            $order->save();

            $order->statusHistory()->create([
                'status' => $newStatus->value,
                'note' => $note,
                'changed_by' => auth()->id(),
            ]);

            return $order->fresh([
                'customer',
                'offer',
                'items',
                'statusHistory.user',
                'inventoryAllocations.product',
                'inventoryAllocations.location',
                'deliveryAgent.location',
                'assignedBy',
            ]);
        });
    }
}
