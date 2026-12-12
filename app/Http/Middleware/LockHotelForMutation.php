<?php

namespace App\Http\Middleware;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\Hotel;
use App\Models\Organization;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class LockHotelForMutation
{
    public function handle(Request $request, Closure $next): Response
    {
        $hotel = $request->route('hotel');
        if ($request->isMethodSafe() || ! $hotel instanceof Hotel) {
            return $next($request);
        }

        return DB::transaction(function () use ($request, $next, $hotel): Response {
            $organization = Organization::query()->lockForUpdate()->findOrFail($hotel->organization_id);
            $property = $organization->hotels()->lockForUpdate()->findOrFail($hotel->getKey());
            $property->setRelation('organization', $organization);
            $request->route()->setParameter('hotel', $property);

            $response = $next($request);
            if (! $response->isSuccessful()) {
                throw new HttpResponseException($response);
            }
            if (! $request->routeIs('auth.hotels.*')
                && ! $request->is('api/v1/hotels/*/configuration/*')) {
                ModuleOneAudit::record($request->user(), 'hotel.module.mutation', $property->public_id, [
                    'action' => class_basename($request->route()->getActionName()),
                ]);
            }

            return $response;
        }, 3);
    }
}
