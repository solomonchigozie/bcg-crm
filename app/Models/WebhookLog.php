<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'webhook_id',
        'event',
        'status',
        'external_id',
        'order_id',
        'request_headers',
        'payload',
        'response_code',
        'error_message',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'request_headers' => 'array',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}