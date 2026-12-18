<?php

namespace App\Modules\ApartmentMaintenance\Services;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\Hotel;
use App\Models\HotelMembership;
use App\Models\MaintenanceFile;
use App\Models\MaintenanceHistory;
use App\Models\MaintenanceTicket;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Modules\ApartmentAvailability\Services\AvailabilityBlockService;
use App\Modules\ApartmentMaintenance\Resources\TicketResource;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MaintenanceService
{
    public const RELATIONS = ['unit', 'staff.user', 'block', 'files:id,maintenance_ticket_id,public_id,name,mime,kind'];

    public function __construct(private ApartmentUnitService $units, private AvailabilityBlockService $blocks) {}

    public function tickets(Hotel $hotel): Builder
    {
        return MaintenanceTicket::where('hotel_id', $hotel->id)->where('organization_id', $hotel->organization_id);
    }

    public function staff(Hotel $hotel): Builder
    {
        return HotelMembership::where('hotel_id', $hotel->id)->where('organization_id', $hotel->organization_id)->where('status', 'active')->whereIn('user_id', OrganizationMembership::where('organization_id', $hotel->organization_id)->where('status', 'active')->select('user_id'))->whereHas('user', fn ($q) => $q->where('status', 'active'))->with('user');
    }

    private function snapshot(MaintenanceTicket $ticket): array
    {
        return (new TicketResource($ticket->load(self::RELATIONS)))->resolve();
    }

    private function record(MaintenanceTicket $ticket, User $actor, string $action, ?array $before, ?string $note = null): array
    {
        $after = $this->snapshot($ticket);
        MaintenanceHistory::forceCreate(['maintenance_ticket_id' => $ticket->id, 'user_id' => $actor->id, 'action' => $action, 'before' => $before, 'after' => $after, 'note' => $note]);
        ModuleOneAudit::record($actor, 'apartment-maintenance.'.$action, $ticket->public_id, ['reference' => $ticket->reference, 'block' => $after['block_id']]);

        return $after;
    }

    private function synchronize(MaintenanceTicket $ticket, User $actor): void
    {
        $block = $ticket->block;
        $required = $ticket->blocks_unit && ! $ticket->closed();
        if ($block && (! $required || $block->apartment_unit_id !== $ticket->apartment_unit_id)) {
            $this->blocks->cancel($block->public_id, $ticket->reference.' · '.$ticket->status.' · maintenance block released', $actor);
            $ticket->availability_block_id = null;
            $block = null;
        }
        if ($required) {
            $data = ['unit_public_id' => $ticket->unit->public_id, 'title' => $ticket->reference.' · '.$ticket->title, 'reason' => 'Maintenance request '.$ticket->reference, 'block_type' => 'maintenance', 'start_date' => $ticket->start_date, 'end_date' => $ticket->end_date];
            $linked = $block ? $this->blocks->update($block->public_id, $data, $actor) : $this->blocks->create($data, $actor);
            $ticket->availability_block_id = $linked->id;
        }
        $ticket->saveOrFail();
    }

    private function occurrence(string $start, string $interval, int $n): CarbonImmutable
    {
        $date = CarbonImmutable::parse($start, 'Africa/Kigali');

        return match ($interval) {
            'daily' => $date->addDays($n),'weekly' => $date->addWeeks($n),'monthly' => $date->addMonthsNoOverflow($n),'quarterly' => $date->addMonthsNoOverflow(3 * $n),'yearly' => $date->addYearsNoOverflow($n)
        };
    }

    public function save(Hotel $hotel, User $actor, array $data, ?string $id): array
    {
        return DB::transaction(function () use ($hotel, $actor, $data, $id) {
            $unit = isset($data['unit_id']) ? $this->units->find($data['unit_id']) : null;
            $interval = $data['recurrence'] ?? null;
            $count = $interval ? (int) $data['occurrences'] : 1;
            $series = $interval ? (string) Str::ulid() : null;
            $results = [];
            for ($i = 0; $i < $count; $i++) {
                $ticket = $id ? $this->tickets($hotel)->where('public_id', $id)->lockForUpdate()->firstOrFail() : new MaintenanceTicket;
                if ($ticket->closed()) {
                    throw ValidationException::withMessages(['status' => 'Reopen this request before editing.']);
                }
                $before = $id ? $this->snapshot($ticket) : null;
                if (! $id) {
                    $ticket->organization_id = $hotel->organization_id;
                    $ticket->hotel_id = $hotel->id;
                    $ticket->status = 'pending';
                    $ticket->reference = 'MT-'.str_pad((string) ($this->tickets($hotel)->count() + 1), 6, '0', STR_PAD_LEFT);
                    $ticket->series = $series;
                    $ticket->recurrence = $interval;
                }
                $ticket->unit()->associate($unit);
                foreach (['title', 'description', 'common_area', 'type', 'category', 'priority', 'start_date', 'end_date', 'blocks_unit', 'currency', 'estimated', 'materials', 'labour', 'other_cost', 'contractor', 'contact'] as $key) {
                    $ticket->$key = $data[$key] ?? null;
                }
                if ($i > 0) {
                    $start = $this->occurrence($data['start_date'], $interval, $i);
                    $duration = (int) CarbonImmutable::parse($data['start_date'], 'Africa/Kigali')->diffInDays(CarbonImmutable::parse($data['end_date'], 'Africa/Kigali'));
                    $ticket->start_date = $start->toDateString();
                    $ticket->end_date = $start->addDays($duration)->toDateString();
                    $ticket->materials = $ticket->labour = $ticket->other_cost = null;
                }
                $this->synchronize($ticket, $actor);
                $results[] = $this->record($ticket, $actor, $id ? 'update' : 'create', $before);
            }

            return ['data' => $results[0], 'count' => $count];
        });
    }

    public function transition(Hotel $hotel, User $actor, string $id, array $data): array
    {
        return DB::transaction(function () use ($hotel, $actor, $id, $data) {
            $ticket = $this->tickets($hotel)->where('public_id', $id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($ticket);
            $status = $data['status'];
            $allowed = match ($ticket->status) {
                'pending' => ['assigned', 'in_progress', 'cancelled'],
                'assigned' => ['assigned', 'in_progress', 'on_hold', 'cancelled'],
                'in_progress' => ['assigned', 'on_hold', 'completed', 'cancelled'],
                'on_hold' => ['assigned', 'in_progress', 'cancelled'],
                'completed','cancelled' => ['pending']
            };
            if (! in_array($status, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'This status change is not allowed. Refresh the request.']);
            }
            if ($status === 'assigned') {
                $staff = isset($data['staff_id']) ? $this->staff($hotel)->where('public_id', $data['staff_id'])->firstOrFail() : null;
                if (! $staff && ! $ticket->contractor) {
                    throw ValidationException::withMessages(['staff_id' => 'Select active property staff or enter a contractor first.']);
                }
                $ticket->hotel_membership_id = $staff?->id;
            }
            if ($status === 'pending') {
                $ticket->hotel_membership_id = null;
            }
            $ticket->status = $status;
            $ticket->completed_at = $status === 'completed' ? now() : null;
            if (in_array($status, ['pending', 'completed', 'cancelled'], true)) {
                $this->synchronize($ticket, $actor);
            } else {
                $ticket->saveOrFail();
            }

            return $this->record($ticket, $actor, $status === 'pending' ? 'reopened' : $status, $before, $data['note'] ?? null);
        });
    }

    public function entry(Hotel $hotel, User $actor, string $id, ?string $note, ?UploadedFile $file, ?string $kind): array
    {
        $ticket = $this->tickets($hotel)->where('public_id', $id)->lockForUpdate()->firstOrFail();
        $before = $this->snapshot($ticket);
        if ($file) {
            MaintenanceFile::forceCreate(['maintenance_ticket_id' => $ticket->id, 'kind' => $kind, 'mime' => $file->getMimeType(), 'name' => Str::limit($file->getClientOriginalName(), 200), 'content' => base64_encode($file->get())]);
        }

        return $this->record($ticket, $actor, $file ? 'upload' : 'note', $before, $note);
    }
}
