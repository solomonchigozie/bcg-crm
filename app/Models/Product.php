<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'sku',
        'slug',
        'cost_price',
        'stock_quantity',
        'low_stock_threshold',
        'image',
        'description',
        'is_active',
        'last_assigned_sales_rep_id',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function offerItems(): HasMany
    {
        return $this->hasMany(OfferItem::class);
    }

    public function isLowStock(): bool
    {
        return $this->stock_quantity <= $this->low_stock_threshold;
    }


    public function paidOfferItems(): HasMany
    {
        return $this->hasMany(OfferItem::class)
            ->where('item_type', 'paid');
    }

    public function giftOfferItems(): HasMany
    {
        return $this->hasMany(OfferItem::class)
            ->where('item_type', 'gift');
    }

    public function inventoryStocks(): HasMany
    {
        return $this->hasMany(InventoryStock::class);
    }

    public function inventoryTransactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function getTotalInventoryQuantityAttribute(): int
    {
        return (int) $this->inventoryStocks()->sum('quantity');
    }

    public function getTotalReservedQuantityAttribute(): int
    {
        return (int) $this->inventoryStocks()->sum('reserved_quantity');
    }

    public function getTotalAvailableQuantityAttribute(): int
    {
        return max(
            0,
            $this->total_inventory_quantity - $this->total_reserved_quantity
        );
    }

    public function assignedSalesReps(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'product_sales_reps')
            ->withTimestamps();
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }
}
