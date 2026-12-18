<?php

namespace App\Modules\ApartmentUnit\Middleware;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApartmentUnitAccess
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

        abort_unless(
            in_array(
                $action,
                config('apartment_units.actions'),
                true
            ),
            403
        );

        $access = app(TenantAccess::class);

        $access->hotel(
            $request->user(),
            $hotel,
            'apartment-units.view'
        )->authorize();

        if ($action !== 'view') {
            $access->hotel(
                $request->user(),
                $hotel,
                'apartment-units.'.$action
            )->authorize();
        }

        $response = $next($request);

        if (
            ! $request->isMethodSafe()
            && $response->isSuccessful()
        ) {
            $unitId = $request->route('unit');

            if (
                ! $unitId
                && method_exists($response, 'getData')
            ) {
                $unitId = $response->getData(true)['data']['public_id'] ?? null;
            }

            ModuleOneAudit::record(
                $request->user(),
                $request->route()->getName()
                    ?? 'apartment-units.'.$action,
                $hotel->public_id,
                [
                    'apartment_unit' => $unitId,
                    'action' => $action,
                ]
            );
        }

        return $response;
    }
}
