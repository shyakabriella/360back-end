<?php

namespace App\Modules\Authentication\Middleware;

use App\Modules\Business\Services\BusinessOnboardingAccess;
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

        if (! $request->is(
            'api/v1/auth/me',
            'api/v1/auth/change-password',
            'api/v1/auth/logout',
            'api/v1/auth/logout-all',
            'api/v1/business-workspace/*'
        )) {
            $pending = app(
                BusinessOnboardingAccess::class
            )->pendingBusinesses($request->user());

            if ($pending !== []) {
                return response()->json([
                    'success' => false,
                    'code' => 'BUSINESS_ONBOARDING_REQUIRED',
                    'message' => 'Complete your business profile before continuing.',
                    'businesses' => $pending,
                ], 403)->header('Cache-Control', 'private, no-store');
            }
        }

        return $next($request);
    }
}
