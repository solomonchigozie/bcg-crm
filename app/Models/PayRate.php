<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayRate extends Model
{
    protected $fillable = [
        'user_id',
        'payment_type',
        'monthly_salary',
        'commission_per_order',
        'upsell_commission_per_sale',
        'delivery_target_count',
        'delivery_target_bonus',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'monthly_salary' => 'decimal:2',
            'commission_per_order' => 'decimal:2',
            'upsell_commission_per_sale' => 'decimal:2',
            'delivery_target_count' => 'integer',
            'delivery_target_bonus' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function paymentLabel(): string
    {
        return match ($this->payment_type) {
            'commission' => 'Commission only',
            'fixed' => 'Fixed monthly salary',
            'fixed_commission' => 'Fixed salary + commission',
            'performance' => 'Fixed salary + performance bonus',
            default => 'Not configured',
        };
    }
}
