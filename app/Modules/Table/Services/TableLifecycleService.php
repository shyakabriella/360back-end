<?php

namespace App\Modules\Table\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\User;
use App\Modules\Outlet\Services\OutletLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TableLifecycleService
{
    public function __construct(
        private OutletLifecycleService $outletLifecycle,
        private TableStatusRules $rules
    ) {}

    public function lockTable(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table
    ): OutletTable {
        $this->outletLifecycle->lockOutlet($hotel, $outlet);

        return OutletTable::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->lockForUpdate()
            ->findOrFail($table->id);
    }

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        array $data
    ): OutletTable {
        $data = Validator::make($data, [
            'name' => [
                'sometimes', 'required', 'string', 'max:100',
            ],
            'code' => [
                'sometimes', 'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'capacity' => [
                'sometimes', 'required', 'integer', 'min:1', 'max:100',
            ],
            'shape' => [
                'sometimes',
                Rule::in(array_keys(config('outlet_tables.shapes'))),
            ],
            'description' => [
                'nullable', 'string', 'max:5000',
            ],
            'service_area_public_id' => [
                'nullable', 'ulid',
            ],
            'qr_ordering_enabled' => [
                'sometimes', 'boolean',
            ],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $table, $data
        ) {
            $table = $this->lockTable($hotel, $outlet, $table);

            if (! $this->rules->canDeactivate($table->service_status)) {
                throw ValidationException::withMessages([
                    'table' => 'Table configuration cannot be changed during active service.',
                ]);
            }

            if (isset($data['code'])) {
                $data['code'] = strtoupper($data['code']);

                $duplicate = OutletTable::withTrashed()
                    ->forOutlet($outlet->id)
                    ->where('code', $data['code'])
                    ->where('id', '!=', $table->id)
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'code' => 'Table code already exists.',
                    ]);
                }
            }

            if (array_key_exists('service_area_public_id', $data)) {
                $table->service_area_id = $data['service_area_public_id']
                    ? $outlet->serviceAreas()
                        ->where('status', 'active')
                        ->where('public_id', $data['service_area_public_id'])
                        ->firstOrFail()
                        ->id
                    : null;
            }

            unset($data['service_area_public_id']);

            $table->fill($data);
            $table->save();

            return $table->fresh();
        });
    }

    public function activate(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        User $actor
    ): OutletTable {
        return DB::transaction(function () use (
            $hotel, $outlet, $table, $actor
        ) {
            $table = $this->lockTable($hotel, $outlet, $table);

            if (! $outlet->fresh()->isActive()) {
                throw ValidationException::withMessages([
                    'outlet' => 'Outlet must be active.',
                ]);
            }

            if (
                $table->service_area_id &&
                ! $table->serviceArea()
                    ->where('status', 'active')
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'table' => 'The assigned service area is inactive.',
                ]);
            }

            $previous = $table->status;

            if ($previous === 'active') {
                return $table;
            }

            $table->status = 'active';
            $table->save();

            $this->recordHistory(
                $table,
                $actor,
                $previous,
                'active',
                'administrative'
            );

            return $table->fresh();
        });
    }

    public function deactivate(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        User $actor,
        ?string $reason = null
    ): OutletTable {
        return DB::transaction(function () use (
            $hotel, $outlet, $table, $actor, $reason
        ) {
            $table = $this->lockTable($hotel, $outlet, $table);

            if (! $this->rules->canDeactivate($table->service_status)) {
                throw ValidationException::withMessages([
                    'table' => 'Table cannot be deactivated during active service.',
                ]);
            }

            $previous = $table->status;

            if ($previous === 'inactive') {
                return $table;
            }

            $table->status = 'inactive';
            $table->save();

            $this->recordHistory(
                $table,
                $actor,
                $previous,
                'inactive',
                'administrative',
                $reason
            );

            return $table->fresh();
        });
    }

    public function recordHistory(
        OutletTable $table,
        User $actor,
        string $previous,
        string $next,
        string $type,
        ?string $reason = null
    ): void {
        $table->statusHistories()->create([
            'changed_by' => $actor->id,
            'previous_status' => $previous,
            'new_status' => $next,
            'change_type' => $type,
            'reason' => $reason,
        ]);
    }
}
