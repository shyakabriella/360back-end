<?php

namespace App\Modules\Table\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Modules\Outlet\Services\OutletLifecycleService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TableLayoutService
{
    public function __construct(
        private OutletLifecycleService $outletLifecycle
    ) {}

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        array $positions
    ): Collection {
        $data = Validator::make([
            'positions' => $positions,
        ], [
            'positions' => ['required', 'array', 'min:1', 'max:100'],
            'positions.*' => [
                'required', 'array:public_id,position_x,position_y',
            ],
            'positions.*.public_id' => [
                'required', 'ulid', 'distinct',
            ],
            'positions.*.position_x' => [
                'required', 'integer', 'min:0', 'max:100000',
            ],
            'positions.*.position_y' => [
                'required', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $data
        ) {
            $this->outletLifecycle->lockOutlet(
                $hotel, $outlet
            );

            $updated = collect();

            foreach ($data['positions'] as $position) {
                $table = OutletTable::query()
                    ->forHotel($hotel->id)
                    ->forOutlet($outlet->id)
                    ->where('public_id', $position['public_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $table->update([
                    'position_x' => $position['position_x'],
                    'position_y' => $position['position_y'],
                ]);

                $updated->push($table->fresh());
            }

            return $updated;
        });
    }
}
