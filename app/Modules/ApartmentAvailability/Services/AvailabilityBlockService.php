<?php

namespace App\Modules\ApartmentAvailability\Services;

use App\Models\ApartmentAvailabilityBlock;
use App\Models\ApartmentAvailabilityHistory;
use App\Models\ApartmentUnit;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AvailabilityBlockService
{
    public function __construct(
        private readonly ApartmentUnitService $units,
        private readonly AvailabilityCalendarService $calendar
    ) {}

    public function query(): Builder
    {
        return $this->calendar->blocks();
    }

    public function find(
        string $publicId
    ): ApartmentAvailabilityBlock {
        return $this->query()
            ->where('public_id', $publicId)
            ->with([
                'unit.category',
                'creator',
                'updater',
                'cancelledBy',
            ])
            ->firstOrFail();
    }

    private function validateData(array $data): array
    {
        $validated = validator($data, [
            'title' => [
                'required',
                'string',
                'max:200',
            ],
            'block_type' => [
                'required',
                Rule::in(
                    config('apartment_availability.block_types')
                ),
            ],
            'start_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after:start_date',
            ],
            'reason' => [
                'required',
                'string',
                'max:5000',
            ],
            'internal_notes' => [
                'nullable',
                'string',
                'max:10000',
            ],
        ])->validate();

        $this->calendar->validatePeriod(
            $validated['start_date'],
            $validated['end_date']
        );

        return $validated;
    }

    private function lockUnit(
        int $unitId,
        bool $includeArchived = false
    ): ApartmentUnit {
        $query = $this->units->query();

        if ($includeArchived) {
            $query->withTrashed();
        }

        return $query
            ->whereKey($unitId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function ensureNoConflict(
        ApartmentUnit $unit,
        string $startDate,
        string $endDate,
        ?int $ignoreBlockId = null
    ): void {
        $conflict = $this->calendar
            ->overlappingBlocks($startDate, $endDate)
            ->where('apartment_unit_id', $unit->id)
            ->when(
                $ignoreBlockId !== null,
                fn (Builder $query): Builder => $query->where('id', '!=', $ignoreBlockId)
            )
            ->lockForUpdate()
            ->first();

        if (ReservationUnit::occupied($unit->hotel_id, $startDate, $endDate)->where('apartment_unit_id', $unit->id)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['start_date' => 'An active reservation or temporary hold overlaps these dates.']);
        }

        if ($conflict) {
            throw ValidationException::withMessages([
                'start_date' => [
                    'This apartment already has an active block '
                    .'within the selected dates.',
                ],
            ]);
        }
    }

    private function ensureActive(
        ApartmentAvailabilityBlock $block
    ): void {
        if ($block->status !== 'active') {
            throw ValidationException::withMessages([
                'status' => [
                    'This availability block has already been cancelled.',
                ],
            ]);
        }
    }

    private function snapshot(
        ApartmentAvailabilityBlock $block
    ): array {
        return [
            'public_id' => $block->public_id,
            'title' => $block->title,
            'block_type' => $block->block_type,
            'start_date' => $block->start_date->format('Y-m-d'),
            'end_date' => $block->end_date->format('Y-m-d'),
            'status' => $block->status,
            'reason' => $block->reason,
            'internal_notes' => $block->internal_notes,
            'cancellation_reason' => $block->cancellation_reason,
            'cancelled_at' => $block->cancelled_at?->toISOString(),
        ];
    }

    private function history(
        ApartmentAvailabilityBlock $block,
        User $user,
        string $action,
        ?array $previous,
        ?array $current,
        ?string $reason = null
    ): void {
        $history = new ApartmentAvailabilityHistory;

        $history->availability_block_id = $block->id;
        $history->performed_by = $user->id;
        $history->action = $action;
        $history->previous_values = $previous;
        $history->new_values = $current;
        $history->reason = $reason;

        $history->saveOrFail();
    }

    public function create(
        array $data,
        User $user
    ): ApartmentAvailabilityBlock {
        $unitData = validator($data, [
            'unit_public_id' => [
                'required',
                'string',
                'ulid',
            ],
        ])->validate();

        $validated = $this->validateData($data);

        return DB::transaction(function () use (
            $unitData,
            $validated,
            $user
        ): ApartmentAvailabilityBlock {

            $unit = $this->units->query()
                ->where(
                    'public_id',
                    $unitData['unit_public_id']
                )
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureNoConflict(
                $unit,
                $validated['start_date'],
                $validated['end_date']
            );

            $block = new ApartmentAvailabilityBlock;

            $block->organization_id = $unit->organization_id;
            $block->hotel_id = $unit->hotel_id;
            $block->apartment_unit_id = $unit->id;

            $block->fill($validated);

            $block->status = 'active';
            $block->created_by = $user->id;
            $block->updated_by = $user->id;

            $block->saveOrFail();

            $this->history(
                $block,
                $user,
                'created',
                null,
                $this->snapshot($block),
                $block->reason
            );

            return $block->load([
                'unit.category',
                'creator',
                'updater',
            ]);
        }, 3);
    }

    public function update(
        string $publicId,
        array $data,
        User $user
    ): ApartmentAvailabilityBlock {
        $existing = $this->query()
            ->where('public_id', $publicId)
            ->firstOrFail();

        return DB::transaction(function () use (
            $existing,
            $data,
            $user
        ): ApartmentAvailabilityBlock {

            $unit = $this->lockUnit(
                $existing->apartment_unit_id
            );

            $block = $this->query()
                ->whereKey($existing->id)
                ->where('apartment_unit_id', $unit->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureActive($block);

            if (
                array_key_exists('unit_public_id', $data)
                && $data['unit_public_id'] !== $unit->public_id
            ) {
                throw ValidationException::withMessages([
                    'unit_public_id' => [
                        'Cancel the existing block before changing apartments.',
                    ],
                ]);
            }

            $previous = $this->snapshot($block);

            $validated = $this->validateData(
                array_merge($previous, $data)
            );

            $this->ensureNoConflict(
                $unit,
                $validated['start_date'],
                $validated['end_date'],
                $block->id
            );

            $block->fill($validated);

            if (! $block->isDirty()) {
                return $block->load([
                    'unit.category',
                    'creator',
                    'updater',
                ]);
            }

            $block->updated_by = $user->id;

            $block->saveOrFail();

            $this->history(
                $block,
                $user,
                'updated',
                $previous,
                $this->snapshot($block),
                $block->reason
            );

            return $block->load([
                'unit.category',
                'creator',
                'updater',
            ]);
        }, 3);
    }

    public function cancel(
        string $publicId,
        string $reason,
        User $user
    ): ApartmentAvailabilityBlock {
        $validated = validator([
            'reason' => trim($reason),
        ], [
            'reason' => [
                'required',
                'string',
                'max:5000',
            ],
        ])->validate();

        $existing = $this->query()
            ->where('public_id', $publicId)
            ->firstOrFail();

        return DB::transaction(function () use (
            $existing,
            $validated,
            $user
        ): ApartmentAvailabilityBlock {

            $unit = $this->lockUnit(
                $existing->apartment_unit_id,
                true
            );

            $block = $this->query()
                ->whereKey($existing->id)
                ->where('apartment_unit_id', $unit->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureActive($block);

            $previous = $this->snapshot($block);

            $block->status = 'cancelled';
            $block->cancelled_by = $user->id;
            $block->cancelled_at = now();
            $block->cancellation_reason = $validated['reason'];
            $block->updated_by = $user->id;

            $block->saveOrFail();

            $this->history(
                $block,
                $user,
                'cancelled',
                $previous,
                $this->snapshot($block),
                $validated['reason']
            );

            return $block->load([
                'unit.category',
                'creator',
                'updater',
                'cancelledBy',
            ]);
        }, 3);
    }

    public function histories(
        string $publicId
    ): Builder {
        $block = $this->query()
            ->where('public_id', $publicId)
            ->firstOrFail();

        return ApartmentAvailabilityHistory::query()
            ->where('availability_block_id', $block->id)
            ->with('performer')
            ->orderByDesc('id');
    }
}
