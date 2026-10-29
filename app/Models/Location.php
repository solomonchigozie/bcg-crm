<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'type',
        'country',
        'state',
        'city',
        'address',
        'delivery_agent_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function deliveryAgent(): BelongsTo
    {
        return $this->belongsTo(DeliveryAgent::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(InventoryStock::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function outgoingTransfers(): HasMany
    {
        return $this->hasMany(
            StockTransfer::class,
            'from_location_id'
        );
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(
            StockTransfer::class,
            'to_location_id'
        );
    }

    public function isDeliveryAgent(): bool
    {
        return $this->type === 'delivery_agent';
    }

    public function isOffice(): bool
    {
        return $this->type === 'office';
    }

    public function isWarehouse(): bool
    {
        return $this->type === 'warehouse';
    }

    public function inventoryStocks()
{
    return $this->hasMany(InventoryStock::class);
}
}