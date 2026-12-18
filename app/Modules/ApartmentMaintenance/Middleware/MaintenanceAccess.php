<?php

namespace App\Modules\ApartmentMaintenance\Middleware;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceAccess
{
    public function handle(
        Request $request,
        Closure $next,
        string $action
    ): Response {
        $hotel = $request->route('hotel');

        abort_unless($hotel instanceof Hotel, 404);

        $property = app(ApartmentUnitService::class)
            ->property();

        abort_unless(
            $hotel->getKey() === $property->getKey(),
            404
        );

        $access = app(TenantAccess::class);

        $access->hotel(
            $request->user(),
            $hotel,
            'apartment-maintenance.view'
        )->authorize();

        if ($action !== 'view') {
            $access->hotel(
                $request->user(),
                $hotel,
                'apartment-maintenance.'.$action
            )->authorize();
        }

        return $next($request);
    }
}
