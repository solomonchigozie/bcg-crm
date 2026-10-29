<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'selling_price',
        'original_price',
        'discount',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OfferItem::class);
    }

    public function paidItems(): HasMany
    {
        return $this->hasMany(OfferItem::class)
            ->where('item_type', 'paid');
    }

    public function giftItems(): HasMany
    {
        return $this->hasMany(OfferItem::class)
            ->where('item_type', 'gift');
    }

    public function getTotalPaidQuantityAttribute(): int
    {
        return $this->paidItems->sum('quantity');
    }

    public function getTotalGiftQuantityAttribute(): int
    {
        return $this->giftItems->sum('quantity');
    }

    public function getTotalItemQuantityAttribute(): int
    {
        return $this->items->sum('quantity');
    }

    public function isActive(): bool
    {
        return $this->is_active;
    }

    public function orders()
{
    return $this->hasMany(Order::class);
}
}