<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarOrderResolutionGateway;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Support\Facades\DB;

class BarTicketRejectionService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarOrderResolutionGateway $resolution,
        private ?HotelSettingsService $settings = null,
    ) {}

    public function reject(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, BarTicket $ticket, User $actor, string $reason): BarTicket
    {
        $reason = BarAudit::reason($reason);

        return DB::transaction(function () use ($hotel, $outlet, $profile, $ticket, $actor, $reason): BarTicket {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $ticket);
            $this->authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.tickets.reject', ['bar_manager']);
            if ($ticket->status === 'rejected') {
                abort_unless($ticket->histories()->where('event', 'ticket_rejected')->where('reason', $reason)->exists(), 409);

                return $ticket;
            }

            $enabled = $this->settings?->get($hotel, 'bar.allow_rejection') ?? config('hotel_defaults.bar.allow_rejection');
            abort_if($ticket->isTerminal() || ! $enabled, 422);
            $items = $ticket->items()->orderBy('id')->lockForUpdate()->get();
            abort_if($items->contains(fn ($item): bool => $item->effectiveReadyQuantity() > 0), 422,
                'Resolve prepared or collected beverages before rejecting the ticket.');
            $previous = $ticket->status;
            $this->resolution->reject($ticket, $actor, $reason);
            $ticket->items()->update(['status' => 'rejected']);
            $ticket->forceFill(['status' => 'rejected', 'rejected_at' => now()])->save();
            BarAudit::ticket($ticket, 'ticket_rejected', $actor, reason: $reason, previousStatus: $previous);

            return $ticket->load('items');
        });
    }
}
