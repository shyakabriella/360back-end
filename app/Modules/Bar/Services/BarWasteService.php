<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarInventoryGateway;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BarWasteService
{
    use SynchronizesBarTicketStatus;

    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarTicketRules $rules,
        private BarOrderGateway $orders,
    ) {}

    public function record(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, BarTicket $ticket, BarTicketItem $item, User $actor, string $operationId, int $quantity, string $reason): BarTicket
    {
        $reason = BarAudit::reason($reason);
        abort_unless(Str::isUlid($operationId) && $quantity > 0, 422);

        return DB::transaction(function () use ($hotel, $outlet, $profile, $ticket, $item, $actor, $operationId, $quantity, $reason): BarTicket {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $ticket);
            $this->authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.waste.record', ['bar_manager']);
            $item = $ticket->items()->lockForUpdate()->findOrFail($item->id);
            $details = ['item_public_id' => $item->public_id, 'quantity' => $quantity];
            if (BarAudit::replayed($ticket, 'waste_recorded', $operationId, $details, $reason)) {
                return $ticket->load('items');
            }

            abort_if($ticket->isTerminal() || $quantity > $item->availableCollectionQuantity(), 422);
            $this->orders->ensureCanPrepare($ticket);

            if (app()->bound(BarInventoryGateway::class)) {
                app(BarInventoryGateway::class)->requestWaste($item, $quantity, $operationId, $reason);
            }

            $item->disposed_quantity += $quantity;
            $item->status = $this->rules->itemStatus($item);
            $item->save();
            $previous = $ticket->status;
            $this->refreshStatus($ticket, disposition: true);
            if ($previous === 'ready' && in_array($ticket->status, ['preparing', 'partially_ready'], true)) {
                abort_if($profile->tickets()->activePreparation()->count() > $profile->maximum_concurrent_tickets, 422,
                    'A preparation slot is required for replacement work.');
            }
            BarAudit::ticket($ticket, 'waste_recorded', $actor, $details, $reason, $previous, $operationId);
            $this->orders->synchronize($ticket);

            return $ticket->load('items');
        });
    }
}
