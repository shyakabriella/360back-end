<?php

namespace App\Modules\Authentication\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        if (! $user || ! $user->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Your account is unavailable.',
            ], 403);
        }

        return $next($request);
    }
}
