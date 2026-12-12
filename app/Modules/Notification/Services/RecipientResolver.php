<?php

namespace App\Modules\Notification\Services;

use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Models\WaiterTableAssignment;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Kitchen\Contracts\KitchenStaffEligibilityVerifier;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use App\Modules\WaiterAssignment\Services\WaiterCoverageRules;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Gate;

final class RecipientResolver
{
    public function __construct(
        private NotificationSources $sources,
        private NotificationAccess $access,
        private WaiterCoverageRules $coverage,
        private Container $container,
    ) {}

    /** @return array{resolved:bool, identities:list<array<string,int>>} */
    public function resolve(object $notification, string $source): array
    {
        $subject = $this->sources->subject($source, $notification->subject_public_id);
        $context = $subject ? $this->sources->context($source, $subject) : null;
        $session = $context['session'] ?? null;
        if ($context === null || $context['hotel_id'] !== (int) $notification->hotel_id
            || $context['outlet_id'] !== (int) $notification->outlet_id
            || $session?->id !== $notification->customer_session_id
            || ! $this->isCurrent($notification, $source, $subject, $session)) {
            return ['resolved' => true, 'identities' => []];
        }

        $outlet = Outlet::find($notification->outlet_id);
        $hotel = class_exists(Hotel::class) ? $outlet?->hotel : null;
        if (! $outlet?->isActive() || $hotel === null) {
            return ['resolved' => false, 'identities' => []];
        }

        $identities = [];
        $participantId = match ($notification->audience) {
            'requester', 'order_customer' => $subject->customer_session_participant_id,
            'collection' => $context['order_participant_id'],
            'host', 'payment' => $session?->participants()->where('participant_type', 'host')->value('id'),
            default => null,
        };

        if ($notification->audience === 'collection') {
            $settings = $this->container->make(NotificationSettings::class);
            if (! $settings->flag($hotel, $source.'.notify_customer_when_ready') || ! str_contains($notification->type, 'ready')) {
                $participantId = null;
            }
        }

        $participant = $participantId ? $session?->participants()->find($participantId) : null;
        if ($participant && $this->access->participant($participant)) {
            $identities[] = ['participant_id' => $participant->id, 'customer_session_id' => $session->id];
        }

        $staff = match ($notification->audience) {
            'waiter', 'assigned_waiter', 'payment', 'collection' => $this->waiters($notification, $source, $subject, $session, $hotel, $outlet),
            'station', 'station_supervisor' => $this->station($notification, $source, $subject, $context['profile'], $hotel, $outlet),
            'supervisor', 'session_supervisor' => $this->supervisors($hotel, $outlet, $notification->audience === 'supervisor' ? 'service-requests.escalate' : 'customer-sessions.approve'),
            default => [],
        };

        if ($notification->audience === 'payment') {
            $staff = array_merge($staff, $this->supervisors($hotel, $outlet, 'customer-sessions.payment.request'));
        }

        foreach (array_unique($staff) as $userId) {
            $identities[] = ['user_id' => $userId];
        }

        return ['resolved' => false, 'identities' => $identities];
    }

    private function isCurrent(object $notification, string $source, object $subject, ?CustomerSession $session): bool
    {
        if ($session?->isTerminal() || $session?->isPendingExpired() || $notification->audience === 'none') {
            return false;
        }

        return match ($notification->type) {
            'request_created', 'request_escalated' => $subject->status === 'pending',
            'priority_changed' => $subject->isActive(),
            'session_requested' => $session?->status === 'pending',
            'payment_requested' => $session?->status === 'payment_pending',
            'ticket_received' => $subject->status === 'pending',
            'ticket_delayed' => $subject->isDelayed(),
            'ticket_accepted', 'preparation_started', 'ticket_assigned', 'ticket_transferred', 'item_quantity_ready', 'ticket_ready' => ! $subject->isTerminal(),
            'order_submitted' => in_array($subject->status, ['submitted', 'acknowledged', 'confirmed'], true),
            default => $source !== 'waiter_assignment' || $subject->isActive(),
        };
    }

    private function waiters(object $notice, string $source, object $subject, ?CustomerSession $session, Hotel $hotel, Outlet $outlet): array
    {
        if (! $session || ! $this->container->bound(WaiterEligibilityVerifier::class)) {
            return [];
        }
        if ($notice->audience === 'collection' && str_contains($notice->type, 'ready')
            && ! $this->container->make(NotificationSettings::class)->flag($hotel, $source.'.notify_waiter_when_ready')) {
            return [];
        }

        $requestAssignment = $source === 'service_request'
            ? WaiterRequestAssignment::query()->active()->where('outlet_id', $outlet->id)
                ->where('customer_session_id', $session->id)->where('customer_service_request_id', $subject->id)->first()
            : null;

        $assignment = match (true) {
            $notice->audience === 'assigned_waiter' && $subject instanceof WaiterRequestAssignment => $subject->sessionAssignment,
            $notice->audience === 'assigned_waiter' => $subject,
            $requestAssignment !== null => $requestAssignment->sessionAssignment,
            default => WaiterSessionAssignment::query()->active()->where('outlet_id', $outlet->id)
                ->where('customer_session_id', $session->id)->first(),
        };

        $profiles = [];
        if ($assignment?->isActive() && (int) $assignment->customer_session_id === (int) $session->id
            && (int) $assignment->outlet_id === (int) $outlet->id) {
            $profiles[] = $assignment->waiterProfile;
        }

        if ($notice->audience !== 'assigned_waiter') {
            $tableAssignments = WaiterTableAssignment::query()->active()->where('outlet_id', $outlet->id)
                ->where('outlet_table_id', $session->outlet_table_id)->with('waiterProfile');
            $profiles[] = (clone $tableAssignments)->primary()->first()?->waiterProfile;
            if (config('waiter_assignment.allow_backup_waiters')) {
                $profiles[] = $tableAssignments->backup()->first()?->waiterProfile;
            }
        }

        foreach ($profiles as $profile) {
            if (! $profile || ! $this->coverage->canCover($profile, $hotel->id, $outlet->id)) {
                continue;
            }
            $user = User::find($profile->user_id);
            $ability = match (true) {
                $source === 'service_request' => 'service-requests.view',
                $notice->audience === 'collection' => $source.'.tickets.collect',
                $source === 'order' => 'orders.view',
                default => 'customer-sessions.view',
            };
            if ($user && $this->access->employee($user, $hotel, $outlet)
                && Gate::forUser($user)->allows($ability, [$hotel, $outlet])
                && $this->container->make(WaiterEligibilityVerifier::class)->isEligible($hotel, $outlet, $user)) {
                return [$user->id];
            }
        }

        return [];
    }

    private function station(object $notice, string $source, object $ticket, object $profile, Hotel $hotel, Outlet $outlet): array
    {
        $contract = $source === 'kitchen' ? KitchenStaffEligibilityVerifier::class : BarStaffEligibilityVerifier::class;
        if (! $this->container->bound($contract) || ! $profile->isActive()) {
            return [];
        }

        $station = $profile->preparationStation;
        if ($station->status !== 'active') {
            return [];
        }

        $assignments = $profile->staffAssignments()->active()->with('user');
        if ($notice->audience === 'station_supervisor') {
            $assignments->where(fn ($query) => $query->where('assignment_role', 'bar_manager')
                ->orWhere('user_id', $ticket->assigned_to));
        } elseif ($ticket->assigned_to !== null) {
            $assignments->where('user_id', $ticket->assigned_to);
        }

        return $assignments->get()->filter(function ($assignment) use ($contract, $source, $station, $hotel, $outlet) {
            $user = $assignment->user;

            return $user && $this->access->employee($user, $hotel, $outlet)
                && Gate::forUser($user)->allows($source.'.tickets.view', [$hotel, $outlet])
                && $this->container->make($contract)->isEligible($hotel, $outlet, $station, $user, $assignment->assignment_role);
        })->pluck('user_id')->all();
    }

    private function supervisors(Hotel $hotel, Outlet $outlet, string $ability): array
    {
        return $this->access->members($outlet)->whereIn('assignment_type', ['manager', 'supervisor'])
            ->with('user')->get()->filter(fn ($membership) => $membership->user
                && $this->access->employee($membership->user, $hotel, $outlet)
                && Gate::forUser($membership->user)->allows($ability, [$hotel, $outlet]))
            ->pluck('user_id')->all();
    }
}
