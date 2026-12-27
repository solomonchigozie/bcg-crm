<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\DeliveryAgent;
use App\Models\User;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'customer_id',
        'offer_id',
        'offer_name',
        'status',
        'subtotal',
        'discount_amount',
        'delivery_fee',
        'total_amount',
        'remittance_status',
        'remitted_amount',
        'remitted_at',
        'remitted_by',
        'payment_method',
        'payment_status',
        'source',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'fbclid',
        'landing_page_url',
        'notes',
        'idempotency_key',
        'confirmed_at',
        'delivered_at',
        'failed_at',
        'whatsapp_number',
        'other_notes',
        'historical_import_key',

        'assigned_user_id',
        'sales_assigned_at',
        'sales_assigned_by',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'remitted_amount' => 'decimal:2',
            'remitted_at' => 'datetime',
            'assigned_at' => 'datetime',

            'confirmed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
            'out_for_delivery_at' => 'datetime',

            'failed_delivery_at' => 'datetime',
            'returned_at' => 'datetime',
            'sales_assigned_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function isNew(): bool
    {
        return $this->status === OrderStatus::NEW->value;
    }

    public function isPendingConfirmation(): bool
    {
        return $this->status === OrderStatus::PENDING_CONFIRMATION->value;
    }

    public function isConfirmed(): bool
    {
        return $this->status === OrderStatus::CONFIRMED->value;
    }

    public function isDelivered(): bool
    {
        return $this->status === OrderStatus::DELIVERED->value;
    }

    public function statusLabel(): string
    {
        return OrderStatus::tryFrom($this->status)?->label()
            ?? ucwords(str_replace('_', ' ', $this->status));
    }
    public function inventoryAllocations(): HasMany
    {
        return $this->hasMany(OrderInventoryAllocation::class);
    }
    public function deliveryAgent(): BelongsTo
    {
        return $this->belongsTo(DeliveryAgent::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function salesAssignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_assigned_by');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
