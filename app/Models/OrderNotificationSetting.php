<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderNotificationSetting extends Model
{
    protected $fillable = [
        'enabled',
        'recipient_emails',
        'notify_assigned_user',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'recipient_emails' => 'array',
            'notify_assigned_user' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::firstOrCreate(
            [],
            [
                'enabled' => true,
                'recipient_emails' => [],
                'notify_assigned_user' => true,
            ]
        );
    }
}