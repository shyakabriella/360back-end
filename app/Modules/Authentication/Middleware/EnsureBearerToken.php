<?php

namespace App\Modules\Authentication\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureBearerToken
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        if (
            ! $request->bearerToken() ||
            ! ($request->user()?->currentAccessToken()
                instanceof PersonalAccessToken)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'A valid Bearer token is required.',
            ], 401);
        }

        return $next($request);
    }
}
