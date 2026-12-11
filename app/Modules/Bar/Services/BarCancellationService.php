<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Contracts\BarOrderResolutionGateway;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BarCancellationService
{
    use SynchronizesBarTicketStatus;

    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarTicketRules $rules,
        private BarOrderResolutionGateway $resolution,
        private BarOrderGateway $orders,
    ) {}

    /** @param array<string, int>|null $targets Cumulative targets keyed by Bar item ULID. Null requests full cancellation. */
    public function cancel(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, BarTicket $ticket, User $actor, string $operationId, string $reason, ?array $targets = null): BarTicket
    {
        $reason = BarAudit::reason($reason);
        abort_unless(Str::isUlid($operationId), 422);
        if ($targets !== null) {
            ksort($targets);
        }

        return DB::transaction(function () use ($hotel, $outlet, $profile, $ticket, $actor, $operationId, $reason, $targets): BarTicket {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $ticket);
            $this->authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.tickets.cancel', ['bar_manager']);
            $request = ['targets' => $targets];
            if (BarAudit::replayed($ticket, 'ticket_cancelled', $operationId, $request, $reason)) {
                return $ticket->load('items');
            }

            abort_if($ticket->isTerminal(), 422);
            $items = $ticket->items()->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
            $requested = $targets ?? $items->map(fn ($item): int => $item->quantity)->all();
            abort_if($requested === [], 422);

            $updates = $authoritativeTargets = $changes = [];
            foreach ($requested as $publicId => $quantity) {
                $item = $items->get($publicId);
                abort_unless($item && is_int($quantity) && $quantity >= $item->cancelled_quantity && $quantity <= $item->quantity - $item->collected_quantity, 422);
                if ($quantity === $item->cancelled_quantity) {
                    continue;
                }

                $disposed = max(0, $item->effectiveReadyQuantity() - ($item->quantity - $quantity));
                $updates[$publicId] = [$quantity, $disposed];
                $authoritativeTargets[$item->order_item_public_id] = $quantity;
                $changes[] = ['item_public_id' => $publicId, 'previous' => $item->cancelled_quantity, 'current' => $quantity, 'prepared_disposed_quantity' => $disposed];
            }

            if ($updates === []) {
                return $ticket->load('items');
            }

            $this->resolution->authorizeCancellation($ticket, $actor, $operationId, $authoritativeTargets, $reason);

            foreach ($updates as $publicId => [$quantity, $disposed]) {
                $item = $items->get($publicId);
                $item->cancelled_quantity = $quantity;
                $item->disposed_quantity += $disposed;
                $item->status = $this->rules->itemStatus($item);
                $item->save();
            }

            $previous = $ticket->status;
            $this->refreshStatus($ticket, disposition: true);
            if ($ticket->status === 'cancelled') {
                $ticket->forceFill(['cancelled_at' => now()])->save();
            }
            BarAudit::ticket($ticket, 'ticket_cancelled', $actor, $request + ['changes' => $changes], $reason, $previous, $operationId);
            $this->orders->synchronize($ticket);

            return $ticket->load('items');
        });
    }
}
