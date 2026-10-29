<?php

namespace App\Services;

use App\Models\User;

class UserSecurityService
{
    /**
     * Invalidate all existing sessions for the user.
     */
    public function invalidateSessions(User $user): void
    {
        $user->increment('session_version');
    }

    /**
     * Deactivate a user and invalidate their existing sessions.
     */
    public function deactivate(User $user): void
    {
        $user->update([
            'is_active' => false,
        ]);

        $this->invalidateSessions($user);
    }

    /**
     * Reactivate a user and invalidate any existing sessions.
     */
    public function activate(User $user): void
    {
        $user->update([
            'is_active' => true,
        ]);

        $this->invalidateSessions($user);
    }
}