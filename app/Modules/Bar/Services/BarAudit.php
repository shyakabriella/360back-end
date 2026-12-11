<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketHistory;
use App\Models\User;
use App\Modules\Bar\Events\BarTicketChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class BarAudit
{
    public static function reason(string $reason): string
    {
        return Validator::make(['reason' => trim($reason)], [
            'reason' => ['required', 'string', 'max:1000'],
        ])->validate()['reason'];
    }

    public static function ticket(BarTicket $ticket, string $event, ?User $actor = null, array $details = [], ?string $reason = null, ?string $previousStatus = null, ?string $operationId = null): void
    {
        $operationId ??= (string) Str::ulid();

        $ticket->histories()->create([
            'operation_id' => $operationId,
            'performed_by' => $actor?->id,
            'actor_type' => $actor ? 'staff' : 'system',
            'event' => $event,
            'previous_status' => $previousStatus ?? $ticket->status,
            'new_status' => $ticket->status,
            'details' => $details,
            'reason' => $reason,
        ]);

        $station = $ticket->barStationProfile->preparationStation;
        event(new BarTicketChanged(
            $operationId, $event, $station->hotel->public_id, $station->outlet->public_id,
            $station->public_id, $ticket->public_id, $ticket->order_public_id,
        ));
    }

    public static function replayed(BarTicket $ticket, string $event, string $operationId, array $request, string $reason): bool
    {
        $history = BarTicketHistory::query()->where('operation_id', $operationId)->first();
        if ($history === null) {
            return false;
        }

        abort_unless($history->bar_ticket_id === $ticket->id && $history->event === $event && $history->reason === $reason
            && array_intersect_key($history->details, $request) == $request, 409);

        return true;
    }

    public static function operation(BarStationProfile $profile, string $event, User $actor, string $subjectPublicId, ?array $previous, array $current, ?string $reason = null): void
    {
        DB::table('bar_operational_histories')->insert([
            'bar_station_profile_id' => $profile->id,
            'performed_by' => $actor->id,
            'event' => $event,
            'subject_public_id' => $subjectPublicId,
            'previous' => $previous === null ? null : json_encode($previous, JSON_THROW_ON_ERROR),
            'current' => json_encode($current, JSON_THROW_ON_ERROR),
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
