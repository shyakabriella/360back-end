<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSession;
use App\Modules\CustomerSession\Events\CustomerSessionClosed;
use Illuminate\Support\Facades\DB;

class SessionExpirationService
{
    public function expirePending(): int
    {
        $expired = 0;

        CustomerSession::query()
            ->where('status', 'pending')
            ->where('request_expires_at', '<=', now())
            ->chunkById(100, function ($sessions) use (&$expired) {
                foreach ($sessions as $candidate) {
                    $changed = DB::transaction(function () use ($candidate) {
                        $session = CustomerSession::query()
                            ->lockForUpdate()
                            ->findOrFail($candidate->id);

                        if (! $session->isPendingExpired()) {
                            return false;
                        }

                        $session->forceFill([
                            'status' => 'expired',
                            'closed_at' => now(),
                            'closure_reason' => 'Pending request expired',
                        ])->save();

                        $session->participants()
                            ->where('status', 'active')
                            ->update([
                                'status' => 'revoked',
                                'revoked_at' => now(),
                            ]);

                        $session->histories()->create([
                            'actor_type' => 'system',
                            'event' => 'session_expired',
                            'previous_status' => 'pending',
                            'new_status' => 'expired',
                        ]);

                        event(new CustomerSessionClosed($session->id));

                        return true;
                    });

                    if ($changed) {
                        $expired++;
                    }
                }
            });

        return $expired;
    }
}
