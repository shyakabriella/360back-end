<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Support\Facades\DB;

class BarEstimateService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarTimingService $timing,
        private BarOrderGateway $orders,
    ) {}

    public function update(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, BarTicket $ticket, User $actor, int $minutes, string $reason): BarTicket
    {
        $reason = BarAudit::reason($reason);

        return DB::transaction(function () use ($hotel, $outlet, $profile, $ticket, $actor, $minutes, $reason): BarTicket {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $ticket);
            $this->authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.tickets.estimate.update', ['bar_manager', 'bartender', 'barista'], $ticket);
            abort_unless($ticket->accepted_at !== null && in_array($ticket->status, ['accepted', 'preparing', 'partially_ready'], true), 422);

            $expected = $this->timing->estimatedReadyAt($ticket->accepted_at, $minutes);
            if ($ticket->estimated_preparation_minutes === $minutes) {
                return $ticket;
            }

            $previous = ['minutes' => $ticket->estimated_preparation_minutes, 'expected_ready_at' => $ticket->estimated_ready_at?->toISOString()];
            $ticket->forceFill(['estimated_preparation_minutes' => $minutes, 'estimated_ready_at' => $expected])->save();
            BarAudit::ticket($ticket, 'estimate_updated', $actor, [
                'previous' => $previous,
                'current' => ['minutes' => $minutes, 'expected_ready_at' => $expected->toISOString()],
            ], $reason);
            $this->orders->synchronize($ticket);

            return $ticket;
        });
    }
}
