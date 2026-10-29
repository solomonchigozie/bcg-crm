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
     * All other statuses can be selected from the current status.
     * The current status itself is omitted from the dropdown.
     */
    public function allowedTransitions(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $status) => $status !== $this
        ));
    }

    public function canTransitionTo(self $status): bool
    {
        return $status !== $this;
    }

    public static function values(): array
    {
        return array_map(
            fn (self $status) => $status->value,
            self::cases()
        );
    }
}
