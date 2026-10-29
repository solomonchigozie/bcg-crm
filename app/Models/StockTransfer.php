<?php

namespace App\Models;

use App\Enums\StockTransferStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    use HasFactory;

    protected $fillable = [
        'transfer_number',
        'from_location_id',
        'to_location_id',
        'status',
        'notes',
        'created_by',
        'received_by',
        'dispatched_at',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => StockTransferStatus::class,
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isPending(): bool
    {
        return $this->status === StockTransferStatus::PENDING;
    }

    public function isInTransit(): bool
    {
        return $this->status === StockTransferStatus::IN_TRANSIT;
    }

    public function isReceived(): bool
    {
        return $this->status === StockTransferStatus::RECEIVED;
    }

    public function isCancelled(): bool
    {
        return $this->status === StockTransferStatus::CANCELLED;
    }

    public function getTotalQuantityAttribute(): int
    {
        return (int) $this->items->sum('quantity');
    }

    public function getTotalReceivedQuantityAttribute(): int
    {
        return (int) $this->items->sum('received_quantity');
    }

    public function getTotalRemainingQuantityAttribute(): int
    {
        return max(
            0,
            $this->total_quantity - $this->total_received_quantity
        );
    }

    public function getTotalDiscrepancyQuantityAttribute(): int
    {
        return (int) $this->items->sum('discrepancy_quantity');
    }
}