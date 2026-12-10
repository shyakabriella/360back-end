<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterAssignmentHistory;
use Illuminate\Support\Facades\DB;
use LogicException;

class WaiterAssignmentHistoryService
{
    public function record(
        Hotel $hotel,
        Outlet $outlet,
        ?User $actor,
        string $event,
        string $subjectType,
        string $subjectPublicId,
        array $details = [],
        ?string $reason = null
    ): WaiterAssignmentHistory {
        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'Assignment history requires a transaction.'
            );
        }

        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        $history = new WaiterAssignmentHistory;

        $history->forceFill([
            'hotel_id' => $hotel->id,
            'outlet_id' => $outlet->id,
            'performed_by' => $actor?->id,
            'actor_type' => $actor ? 'staff' : 'system',
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_public_id' => $subjectPublicId,
            'details' => $details,
            'reason' => $reason,
        ])->save();

        return $history;
    }
}
