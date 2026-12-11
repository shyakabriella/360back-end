<?php

namespace App\Modules\Outlet\Services;

use App\Models\Department;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\OutletServiceArea;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OutletFacilitiesService
{
    public function __construct(
        private OutletLifecycleService $lifecycle
    ) {}

    public function saveArea(
        Hotel $hotel,
        Outlet $outlet,
        array $data,
        ?OutletServiceArea $area = null
    ): OutletServiceArea {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'type' => [
                'required',
                Rule::in(array_keys(config('outlets.area_types'))),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'status' => ['sometimes', 'in:active,inactive'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $data, $area
        ) {
            $outlet = $this->lifecycle->lockOutlet($hotel, $outlet);

            $area = $area
                ? $outlet->serviceAreas()->findOrFail($area->id)
                : new OutletServiceArea;

            $data['code'] = strtoupper($data['code']);

            $duplicate = $outlet->serviceAreas()
                ->withTrashed()
                ->where('code', $data['code'])
                ->when(
                    $area->exists,
                    fn ($query) => $query->where('id', '!=', $area->id)
                )
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'Service area code already exists.',
                ]);
            }

            $area->fill($data);
            $area->outlet_id = $outlet->id;
            $area->save();

            return $area->fresh();
        });
    }

    public function saveStation(
        Hotel $hotel,
        Outlet $outlet,
        array $data,
        ?OutletPreparationStation $station = null
    ): OutletPreparationStation {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'type' => [
                'required',
                Rule::in(array_keys(config('outlets.station_types'))),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'department_public_id' => ['nullable', 'ulid'],
            'status' => ['sometimes', 'in:active,inactive'],
            'default_preparation_minutes' => [
                'nullable', 'integer', 'min:1', 'max:240',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $data, $station
        ) {
            $outlet = $this->lifecycle->lockOutlet($hotel, $outlet);

            $station = $station
                ? $outlet->preparationStations()->findOrFail($station->id)
                : new OutletPreparationStation;

            $data['code'] = strtoupper($data['code']);

            $duplicate = $outlet->preparationStations()
                ->withTrashed()
                ->where('code', $data['code'])
                ->when(
                    $station->exists,
                    fn ($query) => $query->where('id', '!=', $station->id)
                )
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'Preparation station code already exists.',
                ]);
            }

            if (array_key_exists('department_public_id', $data)) {
                $station->department_id = $data['department_public_id']
                    ? Department::query()
                        ->forHotel($hotel->id)
                        ->active()
                        ->where(
                            'public_id',
                            $data['department_public_id']
                        )
                        ->firstOrFail()
                        ->id
                    : null;
            }

            unset($data['department_public_id']);

            $station->fill($data);
            $station->hotel_id = $hotel->id;
            $station->outlet_id = $outlet->id;
            $station->save();

            return $station->fresh();
        });
    }
}
