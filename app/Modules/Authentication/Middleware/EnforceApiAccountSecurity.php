<?php

namespace App\Modules\Authentication\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceApiAccountSecurity
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user('sanctum');

        if (! $user) {
            return $next($request);
        }

        if (! $user->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is unavailable.',
            ], 403);
        }

        $hasAccess = $user->tokenCan('*')
            || ($user->tokenCan('module01') && $request->routeIs('module01.*', 'auth.hotels.*'));

        if (
            ($user->must_change_password || ! $hasAccess)
            && ! $request->is(
                'api/v1/auth/me',
                'api/v1/auth/change-password',
                'api/v1/auth/logout',
                'api/v1/auth/logout-all'
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Password change or full access required.',
            ], 403);
        }

        return $next($request);
    }
}
