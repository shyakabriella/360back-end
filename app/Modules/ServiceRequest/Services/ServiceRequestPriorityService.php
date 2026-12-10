<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerServiceRequest;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\ServiceRequest\Events\ServiceRequestPriorityChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceRequestPriorityService
{
    public function __construct(
        private ServiceRequestLifecycleService $lifecycle
    ) {}

    public function validateInput(array $data): array
    {
        $data = Validator::make($data, [
            'priority' => [
                'required',
                'string',
                Rule::in(
                    config('service_requests.priorities')
                ),
            ],

            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ])->validate();

        $data['reason'] = trim($data['reason']);

        if (blank($data['reason'])) {
            throw ValidationException::withMessages([
                'reason' => 'A valid reason is required.',
            ]);
        }

        return $data;
    }

    public function change(
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $request,
        User $actor,
        array $data
    ): CustomerServiceRequest {
        $data = $this->validateInput($data);

        return DB::transaction(function () use (
            $hotel,
            $outlet,
            $request,
            $actor,
            $data
        ) {
            $request = $this->lifecycle->lockRequest(
                $hotel,
                $outlet,
                $request
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            if (! $request->isActive()) {
                throw ValidationException::withMessages([
                    'request' => 'Only unresolved requests can change priority.',
                ]);
            }

            if (
                $request->customerSession->isTerminal() ||
                $request->customerSession->isPendingExpired()
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Customer session has ended.',
                ]);
            }

            $previous = $request->priority;

            if ($previous === $data['priority']) {
                return $request;
            }

            $request->fillForHistory([
                'priority' => $data['priority'],
            ]);

            ServiceRequestPriorityChanged::record($request, [
                'performed_by' => $actor->id,

                'actor_type' => 'staff',

                'event' => 'priority_changed',

                'previous_status' => $request->status,

                'new_status' => $request->status,

                'reason' => sprintf(
                    '%s -> %s: %s',
                    $previous,
                    $data['priority'],
                    $data['reason']
                ),
            ]);

            return $request->fresh();
        });
    }
}
