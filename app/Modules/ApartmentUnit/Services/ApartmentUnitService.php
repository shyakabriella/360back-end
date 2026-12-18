<?php

namespace App\Modules\ApartmentUnit\Services;

use App\Models\ApartmentCategory;
use App\Models\ApartmentUnit;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApartmentUnitService
{
    public function property(): Hotel
    {
        $publicId = config('apartment_units.property_public_id');
        $code = config('apartment_units.property_code');

        abort_unless(
            $publicId && $code === '360-KABEZA',
            503,
            'Apartment property configuration is missing.'
        );

        return Hotel::query()
            ->where('public_id', $publicId)
            ->where('code', $code)
            ->where('status', 'active')
            ->whereHas('organization', function ($query) {
                $query->where('status', 'active');
            })
            ->firstOrFail();
    }

    public function query()
    {
        $hotel = $this->property();

        return ApartmentUnit::query()
            ->where('hotel_id', $hotel->id)
            ->where('organization_id', $hotel->organization_id);
    }

    public function find(string $publicId): ApartmentUnit
    {
        return $this->query()
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    private function generateCode(Hotel $hotel): string
    {
        $prefix = config('apartment_units.code_prefix', 'UNT');

        $number = ApartmentUnit::withTrashed()
            ->where('hotel_id', $hotel->id)
            ->count() + 1;

        do {
            $code = $prefix.'-'.str_pad(
                (string) $number,
                3,
                '0',
                STR_PAD_LEFT
            );

            $exists = ApartmentUnit::withTrashed()
                ->where('hotel_id', $hotel->id)
                ->where('unit_code', $code)
                ->exists();

            $number++;

        } while ($exists);

        return $code;
    }

    private function category(
        Hotel $hotel,
        string $publicId
    ): ApartmentCategory {
        $category = ApartmentCategory::query()
            ->where('public_id', $publicId)
            ->where('hotel_id', $hotel->id)
            ->where('organization_id', $hotel->organization_id)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_public_id' => [
                    'Select a valid active apartment category.',
                ],
            ]);
        }

        return $category;
    }

    private function validateUnitNumber(
        Hotel $hotel,
        string $number,
        ?ApartmentUnit $current = null
    ): void {
        $query = ApartmentUnit::withTrashed()
            ->where('hotel_id', $hotel->id)
            ->where('unit_number', $number);

        if ($current) {
            $query->where('id', '!=', $current->id);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'unit_number' => [
                    'This unit number is already registered or archived.',
                ],
            ]);
        }
    }

    private function history(
        ApartmentUnit $unit,
        User $user,
        string $action,
        ?string $previousStatus = null,
        ?string $reason = null,
        array $changes = []
    ): void {
        $unit->histories()->forceCreate([
            'performed_by' => $user->id,
            'action' => $action,
            'previous_status' => $previousStatus,
            'new_status' => $unit->operational_status,
            'changes' => $changes,
            'reason' => $reason,
        ]);
    }

    public function create(
        array $data,
        User $user
    ): ApartmentUnit {
        return DB::transaction(function () use ($data, $user) {

            $hotel = Hotel::query()
                ->whereKey($this->property()->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->firstOrFail();

            $category = $this->category(
                $hotel,
                $data['category_public_id']
            );

            $number = mb_strtoupper(trim($data['unit_number']));

            $this->validateUnitNumber($hotel, $number);

            $unit = new ApartmentUnit;

            $unit->organization_id = $hotel->organization_id;
            $unit->hotel_id = $hotel->id;
            $unit->apartment_category_id = $category->id;

            $unit->unit_code = $this->generateCode($hotel);
            $unit->unit_number = $number;

            $unit->name = $data['name'] ?? null;
            $unit->building = $data['building'] ?? null;
            $unit->floor = $data['floor'] ?? null;
            $unit->max_guests = $data['max_guests'] ?? null;
            $unit->size_sqm = $data['size_sqm'] ?? null;
            $unit->furnishing = $data['furnishing'] ?? null;
            $unit->description = $data['description'] ?? null;
            $unit->internal_notes = $data['internal_notes'] ?? null;

            $unit->operational_status = 'active';

            $unit->display_order = (
                $this->query()->max('display_order') ?? 0
            ) + 1;

            $unit->created_by = $user->id;
            $unit->updated_by = $user->id;

            $unit->saveOrFail();

            $this->history(
                $unit,
                $user,
                'created',
                null,
                'Apartment unit registered.'
            );

            return $unit->load('category');

        }, 3);
    }

    public function update(
        string $publicId,
        array $data,
        User $user
    ): ApartmentUnit {
        return DB::transaction(function () use (
            $publicId,
            $data,
            $user
        ) {
            $hotel = Hotel::query()
                ->whereKey($this->property()->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->firstOrFail();

            $unit = $this->query()
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            if (isset($data['category_public_id'])) {
                $category = $this->category(
                    $hotel,
                    $data['category_public_id']
                );

                $unit->apartment_category_id = $category->id;
            }

            if (isset($data['unit_number'])) {
                $number = mb_strtoupper(
                    trim($data['unit_number'])
                );

                $this->validateUnitNumber(
                    $hotel,
                    $number,
                    $unit
                );

                $unit->unit_number = $number;
            }

            $fields = [
                'name',
                'building',
                'floor',
                'max_guests',
                'size_sqm',
                'furnishing',
                'description',
                'internal_notes',
            ];

            foreach ($fields as $field) {
                if (array_key_exists($field, $data)) {
                    $unit->{$field} = $data[$field];
                }
            }

            $changes = array_keys($unit->getDirty());

            if (! empty($changes)) {
                $unit->updated_by = $user->id;
                $unit->saveOrFail();

                $this->history(
                    $unit,
                    $user,
                    'updated',
                    $unit->operational_status,
                    null,
                    ['fields' => $changes]
                );
            }

            return $unit->load('category');

        }, 3);
    }

    public function changeStatus(
        string $publicId,
        string $status,
        User $user,
        ?string $reason = null
    ): ApartmentUnit {
        return DB::transaction(function () use (
            $publicId,
            $status,
            $user,
            $reason
        ) {
            if (! in_array(
                $status,
                config('apartment_units.statuses'),
                true
            )) {
                throw ValidationException::withMessages([
                    'operational_status' => [
                        'Invalid operational status.',
                    ],
                ]);
            }

            $unit = $this->query()
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($status === 'active') {
                $activeCategory = $unit->category()
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->exists();

                if (! $activeCategory) {
                    throw ValidationException::withMessages([
                        'category' => [
                            'The apartment category must be active.',
                        ],
                    ]);
                }
            }

            $previousStatus = $unit->operational_status;

            if ($previousStatus === $status) {
                return $unit->load('category');
            }

            $unit->operational_status = $status;
            $unit->updated_by = $user->id;

            $unit->saveOrFail();

            $this->history(
                $unit,
                $user,
                'status_changed',
                $previousStatus,
                $reason
            );

            return $unit->load('category');

        }, 3);
    }

    public function archive(
        string $publicId,
        User $user,
        ?string $reason = null
    ): void {
        DB::transaction(function () use (
            $publicId,
            $user,
            $reason
        ) {
            $unit = $this->query()
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            $unit->updated_by = $user->id;
            $unit->saveOrFail();

            $this->history(
                $unit,
                $user,
                'archived',
                $unit->operational_status,
                $reason
            );

            if (! $unit->delete()) {
                throw new \RuntimeException(
                    'Apartment unit could not be archived.'
                );
            }
        }, 3);
    }

    public function restore(
        string $publicId,
        User $user
    ): ApartmentUnit {
        return DB::transaction(function () use (
            $publicId,
            $user
        ) {
            $unit = $this->query()
                ->onlyTrashed()
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $unit->category()
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->exists()) {
                throw ValidationException::withMessages([
                    'category' => [
                        'Restore or activate the apartment category first.',
                    ],
                ]);
            }

            $unit->updated_by = $user->id;

            if (! $unit->restore()) {
                throw new \RuntimeException(
                    'Apartment unit could not be restored.'
                );
            }

            $this->history(
                $unit,
                $user,
                'restored',
                $unit->operational_status
            );

            return $unit->load('category');

        }, 3);
    }

    public function reorder(
        string $publicId,
        int $position,
        User $user
    ): ApartmentUnit {
        return DB::transaction(function () use (
            $publicId,
            $position,
            $user
        ) {
            $unit = $this->query()
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->firstOrFail();

            $previous = $unit->display_order;

            $unit->display_order = $position;
            $unit->updated_by = $user->id;

            $unit->saveOrFail();

            $this->history(
                $unit,
                $user,
                'reordered',
                $unit->operational_status,
                null,
                [
                    'previous_order' => $previous,
                    'new_order' => $position,
                ]
            );

            return $unit->load('category');

        }, 3);
    }

    public function statistics(): array
    {
        $query = $this->query();

        return [
            'total' => (clone $query)->count(),

            'active' => (clone $query)
                ->where('operational_status', 'active')
                ->count(),

            'inactive' => (clone $query)
                ->where('operational_status', 'inactive')
                ->count(),

            'maintenance' => (clone $query)
                ->where('operational_status', 'maintenance')
                ->count(),

            'out_of_service' => (clone $query)
                ->where('operational_status', 'out_of_service')
                ->count(),

            'archived' => (clone $query)
                ->onlyTrashed()
                ->count(),
        ];
    }
}
