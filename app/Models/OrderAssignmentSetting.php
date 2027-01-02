<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

class OrderAssignmentSetting extends Model
{
    protected $fillable = [
        'mode',
        'assignment_role_id',
        'last_assigned_user_id',
        'assignment_strategy',
    ];

    public function assignmentRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'assignment_role_id');
    }

    public function lastAssignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_assigned_user_id');
    }

    public static function current(): self
    {
        return static::firstOrCreate(
            [],
            [
                'mode' => 'manual',
                'assignment_role_id' => null,
                'last_assigned_user_id' => null,
            ]
        );
    }

    public function isManual(): bool
    {
        return $this->mode === 'manual';
    }

    public function isAutomatic(): bool
    {
        return $this->mode === 'automatic';
    }
}