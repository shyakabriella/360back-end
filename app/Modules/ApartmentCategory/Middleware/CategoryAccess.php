<?php

namespace App\Modules\ApartmentCategory\Middleware;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CategoryAccess
{
    public function handle(Request $request, Closure $next, string $action): Response
    {
        $hotel = $request->route('hotel');
        abort_unless($hotel instanceof Hotel, 404);
        app(TenantAccess::class)->hotel($request->user(), $hotel, 'apartment-categories.'.$action)->authorize();
        /** Refresh bound children after acquiring the property's mutation lock. */
        if (! $request->isMethodSafe() && $request->route('category')) {
            $query = $hotel->categories();
            if ($action === 'restore') {
                $query->onlyTrashed();
            }
            $category = $query->where('public_id', $request->route('category')->public_id)->lockForUpdate()->firstOrFail();
            $request->route()->setParameter('category', $category);
            if ($image = $request->route('image')) {
                $request->route()->setParameter('image', $category->images()->where('public_id', $image->public_id)->lockForUpdate()->firstOrFail());
            }
        }
        $response = $next($request);
        if (! $request->isMethodSafe() && $response->isSuccessful()) {
            ModuleOneAudit::record($request->user(), $request->route()->getName() ?? 'apartments.'.$action, $hotel->public_id, [
                'category' => $request->route('category')?->public_id ?? $response->getData(true)['data']['public_id'] ?? null,
                'image' => $request->route('image')?->public_id,
            ]);
        }

        return $response;
    }
}
