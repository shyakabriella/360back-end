<?php

namespace App\Modules\Bar\Services;

use App\Models\BarTicket;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use App\Modules\Settings\Services\HotelSettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class BarDelayEscalationService
{
    public function __construct(private BarProfileService $profiles) {}

    public function escalate(BarTicket $candidate, bool $dryRun = false): bool
    {
        $profile = $candidate->barStationProfile;
        $station = $profile->preparationStation;
        $hotel = $station->hotel;
        $outlet = $station->outlet;

        return DB::transaction(function () use ($hotel, $outlet, $profile, $candidate, $dryRun): bool {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $candidate);
            if ($ticket->isTerminal()) {
                return false;
            }

            $settings = app()->bound(HotelSettingsRepository::class)
                ? app(HotelSettingsService::class)->category($hotel, 'notifications')
                : config('hotel_defaults.notifications');
            if (! $settings['escalation_enabled']) {
                return false;
            }

            $seconds = (int) $settings['escalation_seconds'];
            $deadlines = match ($ticket->status) {
                'pending' => ['acceptance' => $ticket->received_at?->copy()->addSeconds($seconds)],
                'accepted' => [
                    'start' => $ticket->accepted_at?->copy()->addSeconds($seconds),
                    'preparation' => $ticket->original_estimated_ready_at ?? $ticket->estimated_ready_at,
                ],
                'preparing', 'partially_ready' => [
                    'preparation' => $ticket->original_estimated_ready_at ?? $ticket->estimated_ready_at,
                    'collection' => $this->collectionDeadline($ticket, $seconds),
                ],
                'ready' => ['collection' => $this->collectionDeadline($ticket, $seconds)],
                default => [],
            };

            $now = now();
            $recorded = $ticket->histories()->where('event', 'ticket_delayed')->get()->pluck('details.type')->all();
            $delays = collect($deadlines)->filter(fn (?CarbonInterface $deadline, string $type): bool => $deadline !== null
                && $deadline->lt($now) && ! in_array($type, $recorded, true));

            if ($dryRun || $delays->isEmpty()) {
                return $delays->isNotEmpty();
            }

            foreach ($delays as $type => $deadline) {
                BarAudit::ticket($ticket, 'ticket_delayed', details: [
                    'type' => $type,
                    'deadline' => $deadline->toISOString(),
                    'delay_seconds' => (int) $deadline->diffInSeconds($now),
                ]);
            }

            if ($profile->automatic_priority_enabled && $ticket->priority === 'normal') {
                $ticket->forceFill(['priority' => 'high'])->save();
                BarAudit::ticket($ticket, 'priority_changed', details: ['previous' => 'normal', 'current' => 'high'], reason: 'Operational deadline exceeded.');
            }

            return true;
        });
    }

    private function collectionDeadline(BarTicket $ticket, int $seconds): ?CarbonInterface
    {
        $available = $ticket->items()->whereRaw('ready_quantity > collected_quantity + disposed_quantity')
            ->get()->keyBy('public_id');
        if ($available->isEmpty()) {
            return null;
        }

        foreach ($ticket->histories()->where('event', 'item_quantity_ready')->lazyById(200) as $history) {
            $item = $available->get($history->details['item_public_id']);
            if ($item && $history->details['total_ready_quantity'] > $item->collected_quantity + $item->disposed_quantity) {
                return $history->created_at->copy()->addSeconds($seconds);
            }
        }

        return $ticket->ready_at?->copy()->addSeconds($seconds);
    }
}
