<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class BarTicketPriorityService
{
    public function __construct(private BarProfileService $profiles, private BarTicketAuthorization $authorization) {}

    public function update(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, BarTicket $ticket, User $actor, string $priority, string $reason): BarTicket
    {
        $reason = BarAudit::reason($reason);
        abort_unless(in_array($priority, config('bar.ticket_priorities'), true), 422);

        return DB::transaction(function () use ($hotel, $outlet, $profile, $ticket, $actor, $priority, $reason): BarTicket {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $ticket);
            $this->authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.tickets.priority.update', ['bar_manager']);
            abort_if($ticket->isTerminal(), 422);

            if ($ticket->priority !== $priority) {
                $previous = $ticket->priority;
                $ticket->forceFill(['priority' => $priority])->save();
                BarAudit::ticket($ticket, 'priority_changed', $actor, ['previous' => $previous, 'current' => $priority], $reason);
            }

            return $ticket;
        });
    }

    public function orderQueue(Builder $query): Builder
    {
        return $query->orderByRaw("CASE WHEN received_at <= ? THEN 0 WHEN priority = 'urgent' THEN 1 WHEN priority = 'high' THEN 2 ELSE 3 END", [now()->subMinutes(30)])
            ->orderBy('received_at')->orderBy('id');
    }
}
