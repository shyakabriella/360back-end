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
use Illuminate\Validation\ValidationException;

class BarTicketLifecycleService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarTicketRules $rules,
        private BarTimingService $timing,
        private BarOrderGateway $orders
    ) {}

    public function lockTicket(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket
    ): array {
        $profile = $this->profiles->lockProfile(
            $hotel, $outlet, $profile
        );

        $ticket = $profile->tickets()
            ->lockForUpdate()
            ->findOrFail($ticket->id);

        return [$profile, $ticket];
    }

    public function accept(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket,
        User $actor,
        ?int $minutes = null
    ): BarTicket {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $ticket, $actor, $minutes
        ) {
            [$profile, $ticket] = $this->lockTicket(
                $hotel, $outlet, $profile, $ticket
            );

            $this->authorization->authorize(
                $actor,
                $hotel,
                $outlet,
                $profile,
                'bar.tickets.accept',
                ['bar_manager', 'bartender', 'barista']
            );

            if ($ticket->status === 'accepted') {
                return $ticket->load('items');
            }

            $this->rules->ensureTransition(
                $ticket->status,
                'accepted'
            );

            $this->orders->ensureCanPrepare($ticket);

            $activeCount = $profile->tickets()
                ->activePreparation()
                ->count();

            if (! $profile->canAcceptTicket($activeCount)) {
                throw ValidationException::withMessages([
                    'bar' => 'Bar is unavailable or at capacity.',
                ]);
            }

            if ($profile->estimate_required && $minutes === null) {
                throw ValidationException::withMessages([
                    'preparation_minutes' => 'An estimated preparation duration is required.',
                ]);
            }

            $minutes ??= $profile->default_preparation_minutes;

            $acceptedAt = now();

            $ticket->forceFill([
                'status' => 'accepted',
                'accepted_by' => $actor->id,
                'assigned_to' => $actor->id,
                'accepted_at' => $acceptedAt,
                'estimated_preparation_minutes' => $minutes,
                'estimated_ready_at' => $this->timing->estimatedReadyAt(
                    $acceptedAt,
                    $minutes
                ),
            ])->save();

            $ticket->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'ticket_accepted',
                'previous_status' => 'pending',
                'new_status' => 'accepted',
                'details' => [
                    'estimated_minutes' => $minutes,
                ],
            ]);

            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }

    public function start(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket,
        User $actor
    ): BarTicket {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile, $ticket, $actor
        ) {
            [$profile, $ticket] = $this->lockTicket(
                $hotel, $outlet, $profile, $ticket
            );

            $this->authorization->authorize(
                $actor,
                $hotel,
                $outlet,
                $profile,
                'bar.tickets.start',
                ['bar_manager', 'bartender', 'barista', 'bar_assistant']
            );

            if ($ticket->status === 'preparing') {
                return $ticket->load('items');
            }

            $this->rules->ensureTransition(
                $ticket->status,
                'preparing'
            );

            abort_unless(
                $profile->canContinuePreparation(),
                422
            );

            $this->orders->ensureCanPrepare($ticket);

            $timestamp = now();

            $items = $ticket->items()
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Ticket has no preparation items.',
                ]);
            }

            foreach ($items as $item) {
                if ($item->status !== 'pending') {
                    throw ValidationException::withMessages([
                        'items' => 'Unexpected preparation item status.',
                    ]);
                }

                $item->forceFill([
                    'status' => 'preparing',
                    'preparation_started_at' => $timestamp,
                ])->save();
            }

            $ticket->forceFill([
                'status' => 'preparing',
                'preparation_started_at' => $timestamp,
            ])->save();

            $ticket->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'preparation_started',
                'previous_status' => 'accepted',
                'new_status' => 'preparing',
            ]);

            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }
}
