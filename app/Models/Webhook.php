<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Webhook extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'token',
        'secret',
        'provider',
        'is_active',
        'field_mapping',
        'settings',
        'last_received_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'field_mapping' => 'array',
            'settings' => 'array',
            'last_received_at' => 'datetime',
            'secret' => 'encrypted',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(WebhookLog::class);
    }
}