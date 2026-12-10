<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerServiceRequest;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\ServiceRequest\Events\ServiceRequestEscalated;
use App\Modules\ServiceRequest\Policies\ServiceRequestAuthorization;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ServiceRequestEscalationService
{
    public function __construct(
        private ServiceRequestLifecycleService $lifecycle,
        private ServiceRequestAuthorization $authorization,
    ) {}

    public function candidates(): Builder
    {
        return CustomerServiceRequest::query()
            ->where('status', 'pending')
            ->whereNull('escalated_at')
            ->where('response_due_at', '<=', now())
            ->whereHas('customerSession', fn (Builder $query) => $query
                ->whereIn('status', ['pending', 'active', 'payment_pending'])
                ->where(fn (Builder $session) => $session->where('status', '!=', 'pending')
                    ->orWhereNull('request_expires_at')
                    ->orWhere('request_expires_at', '>', now())));
    }

    public function automatic(Hotel $hotel, Outlet $outlet, CustomerServiceRequest $request): bool
    {
        return DB::transaction(function () use ($hotel, $outlet, $request): bool {
            $request = $this->lifecycle->lockRequest($hotel, $outlet, $request);

            if (! $this->eligible($request) || ! $request->isOverdue()) {
                return false;
            }

            $seconds = filter_var(app(HotelSettingsService::class)->get($hotel, 'notifications.escalation_seconds'), FILTER_VALIDATE_INT);
            if ($seconds === false || $seconds < 10 || $seconds > 3600) {
                throw ValidationException::withMessages(['escalation' => 'Invalid hotel escalation interval.']);
            }

            if ($request->response_due_at->copy()->addSeconds($seconds)->isFuture()) {
                return false;
            }

            $this->escalate($request, null, 'Response deadline and escalation interval elapsed');

            return true;
        }, 3);
    }

    public function manual(
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $request,
        User $actor,
        string $reason,
    ): CustomerServiceRequest {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']])->validate();

        $this->authorization->authorize($actor, $hotel, $outlet, 'service-requests.escalate', $request);

        return DB::transaction(function () use ($hotel, $outlet, $request, $actor, $reason): CustomerServiceRequest {
            $request = $this->lifecycle->lockRequest($hotel, $outlet, $request);
            $actor = $actor->fresh();
            abort_unless($actor?->isActive(), 403);
            $this->authorization->authorize($actor, $hotel, $outlet, 'service-requests.escalate', $request);

            if ($request->escalated_at !== null) {
                return $request;
            }

            if (! $this->eligible($request)) {
                throw ValidationException::withMessages(['request' => 'Only pending requests in open sessions may be escalated.']);
            }

            $this->escalate($request, $actor, $reason);

            return $request;
        }, 3);
    }

    private function eligible(CustomerServiceRequest $request): bool
    {
        $session = $request->customerSession;

        return $request->status === 'pending'
            && $request->escalated_at === null
            && in_array($session->status, ['pending', 'active', 'payment_pending'], true)
            && ! $session->isPendingExpired();
    }

    private function escalate(CustomerServiceRequest $request, ?User $actor, string $reason): void
    {
        $request->fillForHistory([
            'escalated_at' => now(),
            'priority' => $request->priority === 'normal' ? 'high' : $request->priority,
        ]);

        ServiceRequestEscalated::record($request, [
            'performed_by' => $actor?->id,
            'actor_type' => $actor ? 'staff' : 'system',
            'event' => 'request_escalated',
            'previous_status' => 'pending',
            'new_status' => 'pending',
            'reason' => $reason,
        ]);
    }
}
