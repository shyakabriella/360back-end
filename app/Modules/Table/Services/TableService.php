<?php

namespace App\Modules\Table\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Modules\Outlet\Services\OutletLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TableService
{
    public function __construct(
        private OutletLifecycleService $outletLifecycle
    ) {}

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        array $data
    ): OutletTable {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],

            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],

            'capacity' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],

            'shape' => [
                'sometimes',
                Rule::in(
                    array_keys(config('outlet_tables.shapes'))
                ),
            ],

            'service_area_public_id' => [
                'nullable',
                'ulid',
            ],

            'qr_ordering_enabled' => [
                'sometimes',
                'boolean',
            ],

            'description' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'sort_order' => [
                'sometimes',
                'integer',
                'min:0',
                'max:100000',
            ],

        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $data
        ) {
            $outlet = $this->outletLifecycle
                ->lockOutlet($hotel, $outlet);

            if (! $outlet->isActive()) {
                throw ValidationException::withMessages([
                    'outlet' => 'Outlet must be active.',
                ]);
            }

            $code = strtoupper(trim($data['code']));

            $duplicate = OutletTable::withTrashed()
                ->forHotel($hotel->id)
                ->forOutlet($outlet->id)
                ->where('code', $code)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'Table code already exists in this outlet.',
                ]);
            }

            $areaId = null;

            if (! empty($data['service_area_public_id'])) {
                $areaId = $outlet->serviceAreas()
                    ->where('status', 'active')
                    ->where(
                        'public_id',
                        $data['service_area_public_id']
                    )
                    ->firstOrFail()
                    ->id;
            }

            unset($data['service_area_public_id']);

            $table = new OutletTable(
                array_merge($data, ['code' => $code])
            );

            $table->hotel_id = $hotel->id;
            $table->outlet_id = $outlet->id;
            $table->service_area_id = $areaId;

            $table->status = 'active';
            $table->service_status = 'available';

            $table->save();

            return $table->fresh();
        });
    }
}
