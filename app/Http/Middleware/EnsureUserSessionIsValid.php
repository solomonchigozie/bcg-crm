<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserSessionIsValid
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check()) {
            return $next($request);
        }

        $user = auth()->user();

        /*
        |--------------------------------------------------------------------------
        | Deactivated users
        |--------------------------------------------------------------------------
        */

        if (! $user->is_active) {
            auth()->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('error', 'Your account has been deactivated.');
        }

        /*
        |--------------------------------------------------------------------------
        | Session security version
        |--------------------------------------------------------------------------
        |
        | Every authenticated session stores the user's current security
        | version. When an administrator changes credentials, role or status,
        | that version is incremented and all older sessions become invalid.
        |
        */

        $currentVersion = (int) $user->session_version;

        $sessionVersion = (int) $request->session()->get(
            'auth.session_version',
            0
        );

        /*
        |--------------------------------------------------------------------------
        | First request after login
        |--------------------------------------------------------------------------
        */

        if ($sessionVersion === 0) {
            $request->session()->put(
                'auth.session_version',
                $currentVersion
            );

            return $next($request);
        }

        /*
        |--------------------------------------------------------------------------
        | Session has been invalidated
        |--------------------------------------------------------------------------
        */

        if ($sessionVersion !== $currentVersion) {
            auth()->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with(
                    'error',
                    'Your session has been ended because your account security settings changed.'
                );
        }

        return $next($request);
    }
}