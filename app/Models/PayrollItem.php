<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    protected $fillable = [
        'payroll_run_id',
        'user_id',
        'payment_type',
        'monthly_salary',
        'commission_per_order',
        'commission_orders_count',
        'commission_amount',
        'assigned_orders_count',
        'delivered_orders_count',
        'delivery_target_count',
        'delivery_target_bonus',
        'delivery_target_bonus_earned',
        'total_amount',
        'commission_order_ids',
    ];

    protected function casts(): array
    {
        return [
            'monthly_salary' => 'decimal:2',
            'commission_per_order' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'delivery_target_bonus' => 'decimal:2',
            'delivery_target_bonus_earned' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'commission_order_ids' => 'array',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
