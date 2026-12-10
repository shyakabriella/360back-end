<?php

namespace App\Modules\WaiterAssignment\Policies;

use App\Models\CustomerServiceRequest;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterRequestAssignment;
use App\Modules\ServiceRequest\Contracts\ServiceRequestAssignmentVerifier;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use App\Modules\WaiterAssignment\Services\WaiterAvailabilityRules;
use Illuminate\Database\Eloquent\Builder;

class WaiterServiceRequestVerifier implements ServiceRequestAssignmentVerifier
{
    public function __construct(
        private WaiterEligibilityVerifier $eligibility,
        private WaiterAvailabilityRules $availability
    ) {}

    public function canManage(
        User $user,
        CustomerServiceRequest $request
    ): bool {
        if (
            $user->id === null ||
            $request->id === null ||
            ! $request->isActive()
        ) {
            return false;
        }

        return $this->restrictVisibleRequests(
            CustomerServiceRequest::query(),
            $user
        )
            ->whereKey($request->id)
            ->exists();
    }

    public function restrictVisibleRequests(
        Builder $query,
        User $user
    ): Builder {
        $profileIds = $this->eligibleProfileIds($user);

        if ($profileIds === []) {
            return $query->whereRaw('1 = 0');
        }

        $assignedRequests = WaiterRequestAssignment::query()
            ->select('customer_service_request_id')
            ->active()
            ->whereHas(
                'sessionAssignment',
                function ($assignment) use ($profileIds) {
                    $assignment->active()
                        ->whereIn(
                            'waiter_profile_id',
                            $profileIds
                        );
                }
            );

        return $query
            ->active()
            ->whereHas(
                'customerSession',
                fn ($session) => $session->whereIn(
                    'status',
                    ['active', 'payment_pending']
                )
            )
            ->whereIn(
                'customer_service_requests.id',
                $assignedRequests
            );
    }

    private function eligibleProfileIds(
        User $user
    ): array {
        if (
            $user->id === null ||
            ! $user->fresh()?->isActive()
        ) {
            return [];
        }

        return WaiterProfile::query()
            ->where('user_id', $user->id)
            ->active()
            ->whereIn(
                'availability_status',
                ['available', 'busy']
            )
            ->with(['hotel', 'outlet'])
            ->get()
            ->filter(function ($profile) use ($user) {
                return $profile->hotel &&
                    $profile->outlet &&
                    $profile->outlet->isActive() &&
                    (int) $profile->outlet->hotel_id ===
                        (int) $profile->hotel_id &&
                    $this->availability
                        ->canServeExistingAssignment($profile) &&
                    $this->eligibility->isEligible(
                        $profile->hotel,
                        $profile->outlet,
                        $user
                    );
            })
            ->pluck('id')
            ->all();
    }
}
