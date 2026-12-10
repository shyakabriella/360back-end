<?php

namespace App\Modules\Authentication\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        if (
            $request->user()->must_change_password ||
            ! $request->user()->tokenCan('*')
        ) {
            return response()->json([
                'success' => false,
                'message' => 'You must change your password before proceeding.',
            ], 403);
        }

        return $next($request);
    }
}
