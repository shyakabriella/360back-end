<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Modules\ServiceRequest\Events\ServiceRequestCancelled;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ServiceRequestSessionSynchronizationService
{
    public function candidates(): Builder
    {
        return CustomerSession::query()
            ->whereIn('status', config('customer_sessions.terminal_statuses'))
            ->whereExists(
                CustomerServiceRequest::query()
                    ->selectRaw('1')
                    ->whereColumn('customer_session_id', 'customer_sessions.id')
                    ->active()
                    ->where('request_type', 'call_waiter')
            );
    }

    public function synchronize(int $sessionId): int
    {
        return DB::transaction(function () use ($sessionId): int {
            // Serialize with request creation and Module 09 while taking no parent locks after the session lock.
            $session = CustomerSession::query()->lockForUpdate()->findOrFail($sessionId);
            if (! $session->isTerminal()) {
                return 0;
            }

            $cancelled = 0;
            CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->where('request_type', 'call_waiter')
                ->active()
                ->lockForUpdate()
                ->chunkById(100, function ($requests) use ($session, &$cancelled): void {
                    foreach ($requests as $request) {
                        $previous = $request->status;
                        $reason = 'Customer session '.$session->status;

                        $request->fillForHistory([
                            'status' => 'cancelled',
                            'cancelled_at' => now(),
                            'closure_reason' => $reason,
                        ]);

                        ServiceRequestCancelled::record($request, [
                            'actor_type' => 'system',
                            'event' => 'request_cancelled',
                            'previous_status' => $previous,
                            'new_status' => 'cancelled',
                            'reason' => $reason,
                        ]);

                        $cancelled++;
                    }
                });

            return $cancelled;
        }, 3);
    }
}
