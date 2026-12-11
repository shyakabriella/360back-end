<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BarTicketAssignmentService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarStaffEligibilityVerifier $eligibility,
    ) {}

    public function assign(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, BarTicket $ticket, User $actor, ?BarStaffAssignment $replacement, string $reason, bool $transfer = false): BarTicket
    {
        $reason = BarAudit::reason($reason);

        return DB::transaction(function () use ($hotel, $outlet, $profile, $ticket, $actor, $replacement, $reason, $transfer): BarTicket {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $ticket);
            $ability = $transfer ? 'bar.tickets.transfer' : 'bar.tickets.assign';
            $this->authorization->authorize($actor, $hotel, $outlet, $profile, $ability, ['bar_manager']);
            abort_if($ticket->isTerminal(), 422);

            if (! $transfer && $replacement === null && $ticket->assigned_to !== null) {
                return $ticket;
            }

            $replacement = $replacement === null
                ? $this->leastLoaded($hotel, $outlet, $profile)
                : $profile->staffAssignments()->active()->lockForUpdate()->findOrFail($replacement->id);
            $this->authorization->authorize($replacement->user, $hotel, $outlet, $profile, 'bar.tickets.accept', ['bartender', 'barista']);

            if ($ticket->assigned_to === $replacement->user_id) {
                return $ticket;
            }

            abort_unless($transfer === ($ticket->assigned_to !== null), 409);
            $previous = $ticket->assigned_to;
            $ticket->forceFill(['assigned_to' => $replacement->user_id])->save();
            BarAudit::ticket($ticket, $transfer ? 'ticket_transferred' : 'ticket_assigned', $actor, [
                'previous_employee_id' => $previous,
                'current_employee_id' => $replacement->user_id,
            ], $reason);

            return $ticket;
        });
    }

    private function leastLoaded(Hotel $hotel, Outlet $outlet, BarStationProfile $profile): BarStaffAssignment
    {
        $station = $profile->preparationStation;
        $workload = $profile->tickets()->unresolved()->whereNotNull('assigned_to')->select('assigned_to')
            ->selectRaw('COUNT(*) AS total')->groupBy('assigned_to')->pluck('total', 'assigned_to');
        $assignment = $profile->staffAssignments()->active()->whereIn('assignment_role', config('bar.preparation_roles'))
            ->with('user')->orderBy('id')->get()
            ->sortBy(fn (BarStaffAssignment $assignment): int => (int) $workload->get($assignment->user_id, 0))
            ->first(fn (BarStaffAssignment $assignment): bool => $this->eligibility->isEligible(
                $hotel, $outlet, $station, $assignment->user, $assignment->assignment_role,
            ) && Gate::forUser($assignment->user)->allows('bar.tickets.accept', [$hotel, $outlet]));
        abort_unless($assignment, 422, 'No eligible employee is available for assignment.');

        return $assignment;
    }
}
