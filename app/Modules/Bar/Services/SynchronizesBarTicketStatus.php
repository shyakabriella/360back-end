<?php

namespace App\Modules\Bar\Services;

use App\Models\BarTicket;
use Illuminate\Support\Facades\DB;

trait SynchronizesBarTicketStatus
{
    private function refreshStatus(
        BarTicket $ticket,
        bool $disposition = false
    ): void {

        if (DB::transactionLevel() < 1) {
            throw new \LogicException(
                'Bar status synchronization requires a transaction.'
            );
        }

        $items = $ticket->items()
            ->lockForUpdate()
            ->get();

        $next = $this->rules->aggregateStatus(
            $items
        );

        if ($disposition && $next === 'preparing' && in_array($ticket->status, ['pending', 'accepted'], true)) {
            $next = $ticket->status;
        }

        if (! $disposition && ! ($ticket->status === 'accepted' && in_array($next, ['partially_ready', 'ready'], true))) {
            $this->rules->ensureTransition($ticket->status, $next);
        }

        $ticket->status = $next;

        if (in_array($next, ['ready', 'collected'], true)) {
            $ticket->ready_at ??= now();
        }

        if ($next === 'collected') {
            $ticket->collected_at ??= now();
        }

        $ticket->save();
    }
}
