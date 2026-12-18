<?php

namespace App\Modules\ApartmentAvailability\Middleware;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\MaintenanceTicket;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AvailabilityAccess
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
                config('apartment_availability.actions', []),
                true
            ),
            403
        );

        $access = app(TenantAccess::class);

        $access->hotel(
            $request->user(),
            $hotel,
            'apartment-availability.view'
        )->authorize();

        if ($action !== 'view') {
            $access->hotel(
                $request->user(),
                $hotel,
                'apartment-availability.'.$action
            )->authorize();
        }

        if (in_array($action, ['update', 'cancel'], true) && MaintenanceTicket::where('hotel_id', $hotel->id)
            ->whereHas('block', fn ($query) => $query->where('public_id', $request->route('block')))->exists()) {
            throw ValidationException::withMessages(['block' => 'Manage this linked block from Maintenance.']);
        }

        $response = $next($request);

        if (
            ! $request->isMethodSafe()
            && $response->isSuccessful()
        ) {
            $blockId = $request->route('block');

            if (
                ! $blockId
                && method_exists($response, 'getData')
            ) {
                $blockId = $response->getData(true)['data']['public_id'] ?? null;
            }

            ModuleOneAudit::record(
                $request->user(),
                $request->route()->getName()
                    ?? 'apartment-availability.'.$action,
                $hotel->public_id,
                [
                    'availability_block' => $blockId,
                    'action' => $action,
                ]
            );
        }

        return $response;
    }
}
