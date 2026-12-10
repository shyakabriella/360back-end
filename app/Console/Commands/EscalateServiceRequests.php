<?php

namespace App\Console\Commands;

use App\Modules\ServiceRequest\Services\ServiceRequestEscalationService;
use App\Modules\ServiceRequest\Services\ServiceRequestSessionSynchronizationService;
use Illuminate\Console\Command;
use Throwable;

class EscalateServiceRequests extends Command
{
    protected $signature = 'irp:service-requests-escalate {--reconcile : Also reconcile terminal customer sessions}';

    protected $description = 'Escalate unanswered customer service requests';

    public function handle(
        ServiceRequestEscalationService $escalation,
        ServiceRequestSessionSynchronizationService $synchronization,
    ): int {
        $examined = $escalated = $cancelled = $failed = 0;

        foreach ($escalation->candidates()->with('customerSession')->lazyById(100) as $request) {
            $examined++;
            try {
                $session = $request->customerSession;
                if (! $session->hotel || ! $session->outlet) {
                    throw new \RuntimeException('Missing hotel or outlet');
                }
                $escalated += (int) $escalation->automatic($session->hotel, $session->outlet, $request);
            } catch (Throwable $exception) {
                $failed++;
                $this->error(sprintf('Request %s failed (%s).', $request->public_id, class_basename($exception)));
            }
        }

        if ($this->option('reconcile')) {
            foreach ($synchronization->candidates()->lazyById(100) as $session) {
                try {
                    $cancelled += $synchronization->synchronize($session->id);
                } catch (Throwable $exception) {
                    $failed++;
                    $this->error(sprintf('Session %s reconciliation failed (%s).', $session->public_id, class_basename($exception)));
                }
            }
        }

        $this->info("Examined: {$examined}. Escalated: {$escalated}. Reconciled: {$cancelled}. Failed: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
