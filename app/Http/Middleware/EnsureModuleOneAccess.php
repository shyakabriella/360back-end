<?php

namespace App\Http\Middleware;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleOneAccess
{
    public function __construct(private TenantAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (array_key_exists('status', $user->getAttributes())) {
            abort_unless($user->getRawOriginal('status') === 'active', 403);
        }
        if ($request->bearerToken() !== null) {
            abort_unless(method_exists($user, 'tokenCan') && $user->tokenCan('module01'), 403);
        }

        $response = $next($request);
        if ($request->isMethodSafe() && $response->isSuccessful() && $this->access->hasPlatformGrant($user)) {
            $route = $request->route();
            $subject = $route->parameter('hotel') ?? $route->parameter('organization') ?? $route->parameter('role')
                ?? $request->query('hotel') ?? $request->query('organization');
            $publicId = $subject instanceof Model ? $subject->getRouteKey() : $subject;
            ModuleOneAudit::record($user, 'platform.read', Str::isUlid($publicId) ? $publicId : null, [
                'route' => $route->getName(),
            ]);
        }

        return $response;
    }
}
