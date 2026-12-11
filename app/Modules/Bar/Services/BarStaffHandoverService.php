<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BarStaffHandoverService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarStaffAssignmentService $assignments,
    ) {}

    public function transfer(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, BarStaffAssignment $previous, BarStaffAssignment $replacement, User $actor, string $reason): BarStaffAssignment
    {
        $reason = BarAudit::reason($reason);

        return DB::transaction(function () use ($hotel, $outlet, $profile, $previous, $replacement, $actor, $reason): BarStaffAssignment {
            $profile = $this->profiles->lockProfile($hotel, $outlet, $profile);
            $actor = $actor->fresh();
            abort_unless($actor?->isActive(), 403);
            Gate::forUser($actor)->authorize('bar.staff.release', [$hotel, $outlet]);
            Gate::forUser($actor)->authorize('bar.tickets.transfer', [$hotel, $outlet]);
            $previous = $profile->staffAssignments()->lockForUpdate()->findOrFail($previous->id);
            $replacement = $profile->staffAssignments()->active()->lockForUpdate()->findOrFail($replacement->id);
            abort_if($previous->user_id === $replacement->user_id, 422);
            $this->authorization->authorize($replacement->user, $hotel, $outlet, $profile, 'bar.tickets.accept', ['bartender', 'barista']);

            if (! $previous->isActive()) {
                $history = DB::table('bar_operational_histories')->where('bar_station_profile_id', $profile->id)
                    ->where('subject_public_id', $previous->public_id)->where('event', 'staff_transferred')->first();
                abort_unless($history && $history->reason === $reason
                    && json_decode($history->current, true, flags: JSON_THROW_ON_ERROR)['assignment'] === $replacement->public_id, 409);

                return $previous;
            }

            $tickets = $profile->tickets()->unresolved()->where('assigned_to', $previous->user_id)->orderBy('id')->lockForUpdate()->get();
            foreach ($tickets as $ticket) {
                $ticket->forceFill(['assigned_to' => $replacement->user_id])->save();
                BarAudit::ticket($ticket, 'ticket_transferred', $actor, [
                    'previous_employee_id' => $previous->user_id,
                    'current_employee_id' => $replacement->user_id,
                ], $reason);
            }

            $released = $this->assignments->release($hotel, $outlet, $profile, $previous, $actor, $reason);
            BarAudit::operation($profile, 'staff_transferred', $actor, $previous->public_id,
                ['assignment' => $previous->public_id], ['assignment' => $replacement->public_id], $reason);

            return $released;
        });
    }
}
