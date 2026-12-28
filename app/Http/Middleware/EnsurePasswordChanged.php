<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A student issued a temporary password must set their own before reaching any
 * other protected page. Applied to authenticated areas; the change-password and
 * logout routes are exempt so the user can actually complete the change.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null
            && $user->force_password_change
            && ! \App\Services\Students\StudentActing::active()   // the student still has to; staff looking in must not
            && ! $request->routeIs('password.change', 'password.change.update', 'logout')
        ) {
            // Remember where they were going (e.g. a shared feedback link) so the change can return there.
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                redirect()->setIntendedUrl($request->fullUrl());
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
