<?php

namespace App\Modules\ServiceRequest\Policies;

use App\Models\CustomerServiceRequest;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Outlet\Services\OutletAccess;
use App\Modules\ServiceRequest\Contracts\ServiceRequestAssignmentVerifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ServiceRequestAuthorization
{
    public function authorize(
        User $user,
        Hotel $hotel,
        Outlet $outlet,
        string $permission,
        ?CustomerServiceRequest $request = null
    ): void {
        abort_unless(
            $hotel->id !== null &&
            $outlet->id !== null &&
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        if ($request) {
            $session = $request->customerSession;

            abort_unless(
                $session &&
                (int) $session->hotel_id === (int) $hotel->id &&
                (int) $session->outlet_id === (int) $outlet->id,
                404
            );
        }

        abort_unless($user->isActive(), 403);
        Gate::forUser($user)->authorize($permission, [$hotel, $outlet]);

        abort_unless(
            app(OutletAccess::class)
                ->visible(Outlet::query(), $user, $hotel)
                ->whereKey($outlet->getKey())
                ->exists(),
            404
        );

        if (! $request) {
            return;
        }

        if ($this->canViewAll($user, $hotel, $outlet)) {
            return;
        }

        abort_unless(
            app()->bound(ServiceRequestAssignmentVerifier::class),
            403
        );

        abort_unless(
            app(ServiceRequestAssignmentVerifier::class)
                ->canManage($user, $request),
            403
        );
    }

    public function visibleQuery(
        User $user,
        Hotel $hotel,
        Outlet $outlet
    ): Builder {
        $this->authorize(
            $user,
            $hotel,
            $outlet,
            'service-requests.view'
        );

        $query = CustomerServiceRequest::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id);

        if ($this->canViewAll($user, $hotel, $outlet)) {
            return $query;
        }

        abort_unless(
            app()->bound(ServiceRequestAssignmentVerifier::class),
            403
        );

        $assigned = app(ServiceRequestAssignmentVerifier::class)
            ->restrictVisibleRequests(CustomerServiceRequest::query(), $user)
            ->select('customer_service_requests.id');

        return $query->whereIn('customer_service_requests.id', $assigned);
    }

    private function canViewAll(
        User $user,
        Hotel $hotel,
        Outlet $outlet
    ): bool {
        return Gate::forUser($user)->allows(
            'service-requests.view-all',
            [$hotel, $outlet]
        );
    }
}
