<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderInventoryAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'location_id',
        'source_location_id',
        'quantity',
        'reserved_quantity',
        'consumed_quantity',
        'released_quantity',
        'returned_quantity',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'product_id' => 'integer',
            'location_id' => 'integer',
            'source_location_id' => 'integer',
            'quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'consumed_quantity' => 'integer',
            'released_quantity' => 'integer',
            'returned_quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function sourceLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'source_location_id');
    }

    public function getRemainingReservedQuantityAttribute(): int
    {
        return max(
            0,
            (int) $this->reserved_quantity
                - (int) $this->consumed_quantity
                - (int) $this->released_quantity
        );
    }

    public function getRemainingQuantityAttribute(): int
    {
        return max(
            0,
            (int) $this->quantity
                - (int) $this->consumed_quantity
        );
    }
}