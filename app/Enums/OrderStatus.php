<?php

namespace App\Enums;

enum OrderStatus: string
{
    case NEW = 'new';
    case PENDING_CONFIRMATION = 'pending_confirmation';
    case NOT_PICKING_CALLS = 'not_picking_calls';
    case SWITCHED_OFF = 'switched_off';
    case RESCHEDULED = 'rescheduled';
    case CONFIRMED = 'confirmed';
    case PROCESSING = 'processing';
    case ASSIGNED = 'assigned';
    case OUT_FOR_DELIVERY = 'out_for_delivery';
    case DELIVERED_NOT_REMITTED = 'delivered_not_remitted';
    case DELIVERED = 'delivered';
    case FAILED_DELIVERY = 'failed_delivery';
    case RETURNED = 'returned';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'New',
            self::PENDING_CONFIRMATION => 'Pending Confirmation',
            self::NOT_PICKING_CALLS => 'Not Picking Calls',
            self::SWITCHED_OFF => 'Switched Off',
            self::RESCHEDULED => 'Rescheduled',
            self::CONFIRMED => 'Confirmed',
            self::PROCESSING => 'Processing',
            self::ASSIGNED => 'Assigned',
            self::OUT_FOR_DELIVERY => 'Out for Delivery',
            self::DELIVERED_NOT_REMITTED => 'Delivered-Not Remitted',
            self::DELIVERED => 'Delivered',
            self::FAILED_DELIVERY => 'Failed Delivery',
            self::RETURNED => 'Returned',
            self::CANCELLED => 'Cancelled',
        };
    }

    /**
     * Returns only the statuses permitted from the current workflow stage.
     * Inventory and assignment requirements are enforced separately by the service.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(bool $hasDeliveryAgent = false): array
    {
        // These statuses are used both before confirmation and during delivery..
        // When an agent remains assigned, keep delivery-stage options available.
        if ($hasDeliveryAgent && in_array($this, [
            self::NOT_PICKING_CALLS,
            self::SWITCHED_OFF,
            self::RESCHEDULED,
        ], true)) {
            $allowed = [
                self::OUT_FOR_DELIVERY,
                self::RESCHEDULED,
                self::NOT_PICKING_CALLS,
                self::SWITCHED_OFF,
                self::FAILED_DELIVERY,
                self::RETURNED,
            ];

            return array_values(array_filter(
                $allowed,
                fn (self $status) => $status !== $this
            ));
        }

        $allowed = match ($this) {
            self::NEW,
            self::PENDING_CONFIRMATION,
            self::NOT_PICKING_CALLS,
            self::SWITCHED_OFF,
            self::RESCHEDULED => [
                self::NEW,
                self::PENDING_CONFIRMATION,
                self::NOT_PICKING_CALLS,
                self::SWITCHED_OFF,
                self::RESCHEDULED,
                self::CONFIRMED,
                self::PROCESSING,
                self::CANCELLED,
            ],
            self::CONFIRMED => [
                self::PROCESSING,
                self::RESCHEDULED,
                self::NOT_PICKING_CALLS,
                self::SWITCHED_OFF,
                self::CANCELLED,
            ],
            self::PROCESSING => [
                self::CONFIRMED,
                self::RESCHEDULED,
                self::NOT_PICKING_CALLS,
                self::SWITCHED_OFF,
                self::ASSIGNED,
                self::CANCELLED,
            ],
            self::ASSIGNED => [
                self::OUT_FOR_DELIVERY,
                self::RESCHEDULED,
                self::NOT_PICKING_CALLS,
                self::SWITCHED_OFF,
                self::FAILED_DELIVERY,
                self::RETURNED,
            ],
            self::OUT_FOR_DELIVERY => [
                self::DELIVERED_NOT_REMITTED,
                self::DELIVERED,
                self::RESCHEDULED,
                self::NOT_PICKING_CALLS,
                self::SWITCHED_OFF,
                self::FAILED_DELIVERY,
                self::RETURNED,
            ],
            self::DELIVERED_NOT_REMITTED => [
                self::DELIVERED,
            ],
            self::FAILED_DELIVERY => [
                self::RESCHEDULED,
                self::RETURNED,
            ],
            self::RETURNED => [
                self::PROCESSING,
                self::RESCHEDULED,
                self::NOT_PICKING_CALLS,
                self::SWITCHED_OFF,
                self::CANCELLED,
            ],
            self::DELIVERED,
            self::CANCELLED => [],
        };

        return array_values(array_filter(
            $allowed,
            fn (self $status) => $status !== $this
        ));
    }

    public function canTransitionTo(self $status, bool $hasDeliveryAgent = false): bool
    {
        foreach ($this->allowedTransitions($hasDeliveryAgent) as $allowedStatus) {
            if ($allowedStatus === $status) {
                return true;
            }
        }

        return false;
    }

    public static function values(): array
    {
        return array_map(
            fn (self $status) => $status->value,
            self::cases()
        );
    }
}
