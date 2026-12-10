<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerServiceRequest;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\ServiceRequest\Contracts\ServiceRequestResolutionVerifier;
use App\Modules\ServiceRequest\Events\ServiceRequestAcknowledged;
use App\Modules\ServiceRequest\Events\ServiceRequestCancelled;
use App\Modules\ServiceRequest\Events\ServiceRequestCompleted;
use App\Modules\ServiceRequest\Events\ServiceRequestRejected;
use App\Modules\ServiceRequest\Events\ServiceRequestStarted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ServiceRequestLifecycleService
{
    public function __construct(
        private SessionApprovalService $sessions,
        private ServiceRequestStatusRules $rules
    ) {}

    public function lockRequest(
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $request
    ): CustomerServiceRequest {
        $session = $request->customerSession()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->firstOrFail();

        [$table, $session] = $this->sessions->lockContext(
            $hotel, $outlet, $session
        );

        return CustomerServiceRequest::query()
            ->where('customer_session_id', $session->id)
            ->lockForUpdate()
            ->findOrFail($request->id);
    }

    public function transition(
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $request,
        User $actor,
        string $next,
        ?string $reason = null
    ): CustomerServiceRequest {
        Validator::make([
            'status' => $next,
            'reason' => $reason,
        ], [
            'status' => [
                'required',
                'in:acknowledged,in_progress,completed,cancelled,rejected',
            ],
            'reason' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        if (
            $this->rules->requiresReason($next) &&
            blank($reason)
        ) {
            throw ValidationException::withMessages([
                'reason' => 'A valid reason is required.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $request,
            $actor, $next, $reason
        ) {
            $request = $this->lockRequest(
                $hotel, $outlet, $request
            );

            abort_unless($actor->fresh()?->isActive(), 403);

            $previous = $request->status;

            if ($previous === $next) {
                return $request;
            }

            $this->rules->ensureTransition(
                $previous, $next
            );

            if (
                in_array(
                    $next,
                    ['acknowledged', 'in_progress'],
                    true
                ) &&
                ($request->customerSession->isTerminal() || $request->customerSession->isPendingExpired())
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Customer session has ended.',
                ]);
            }

            if (
                $next === 'completed' &&
                in_array(
                    $request->request_type,
                    [
                        'make_order',
                        'request_payment',
                        'request_cancellation',
                    ],
                    true
                )
            ) {
                $this->ensureResolution($request);
            }

            $attributes = [
                'status' => $next,
            ];

            $timestamp = now();

            switch ($next) {
                case 'acknowledged':
                    $attributes['acknowledged_by'] = $actor->id;
                    $attributes['acknowledged_at'] = $timestamp;
                    break;

                case 'in_progress':
                    $attributes['started_at'] = $timestamp;
                    break;

                case 'completed':
                    $attributes['completed_by'] = $actor->id;
                    $attributes['completed_at'] = $timestamp;
                    $attributes['closed_by'] = $actor->id;
                    break;

                case 'cancelled':
                    $attributes['cancelled_at'] = $timestamp;
                    $attributes['closed_by'] = $actor->id;
                    $attributes['closure_reason'] = $reason;
                    break;

                case 'rejected':
                    $attributes['rejected_at'] = $timestamp;
                    $attributes['closed_by'] = $actor->id;
                    $attributes['closure_reason'] = $reason;
                    break;
            }

            $request->fillForHistory($attributes);

            $event = match ($next) {
                'acknowledged' => ServiceRequestAcknowledged::class,
                'in_progress' => ServiceRequestStarted::class,
                'completed' => ServiceRequestCompleted::class,
                'cancelled' => ServiceRequestCancelled::class,
                'rejected' => ServiceRequestRejected::class,
            };

            $event::record($request, [
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'request_'.$next,
                'previous_status' => $previous,
                'new_status' => $next,
                'reason' => $reason,
            ]);

            return $request->fresh();
        });
    }

    private function ensureResolution(
        CustomerServiceRequest $request
    ): void {
        $contract = ServiceRequestResolutionVerifier::class;

        if (
            ! app()->bound($contract) ||
            ! app($contract)->canComplete($request)
        ) {
            throw ValidationException::withMessages([
                'request' => 'The required service resolution has not been verified.',
            ]);
        }
    }
}
