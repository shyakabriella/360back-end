<?php

namespace App\Modules\QrCode\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\User;
use App\Modules\Outlet\Services\OutletLifecycleService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BulkQrCodeService
{
    public function __construct(
        private TableQrCodeService $qrCodes,
        private OutletLifecycleService $outlets
    ) {}

    public function generate(
        Hotel $hotel,
        Outlet $outlet,
        User $actor,
        array $tableIds
    ): Collection {
        $data = Validator::make([
            'tables' => $tableIds,
        ], [
            'tables' => ['required', 'array', 'min:1', 'max:100'],
            'tables.*' => ['required', 'ulid', 'distinct'],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $actor, $data
        ) {
            $outlet = $this->outlets->lockOutlet(
                $hotel, $outlet
            );

            $generated = collect();

            foreach ($data['tables'] as $publicId) {
                $table = OutletTable::query()
                    ->forHotel($hotel->id)
                    ->forOutlet($outlet->id)
                    ->where('public_id', $publicId)
                    ->firstOrFail();

                $generated->push(
                    $this->qrCodes->generate(
                        $hotel,
                        $outlet,
                        $table,
                        $actor
                    )
                );
            }

            return $generated;
        });
    }
}
