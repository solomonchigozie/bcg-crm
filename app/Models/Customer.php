<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'address',
        'city',
        'state',
        'landmark',
        'notes',
        'review_status',
        'review_note',
        'review_updated_by',
        'review_updated_at',
        'last_order_at',
    ];

    protected function casts(): array
    {
        return [
            'last_order_at' => 'datetime',
            'review_updated_at' => 'datetime',
        ];
    }

    public function reviewUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'review_updated_by');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9+]/', '', $phone);

        if (str_starts_with($phone, '+234')) {
            return '234' . substr($phone, 4);
        }

        if (str_starts_with($phone, '234')) {
            return $phone;
        }

        if (str_starts_with($phone, '0')) {
            return '234' . substr($phone, 1);
        }

        return $phone;
    }
}