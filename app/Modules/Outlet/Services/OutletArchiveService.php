<?php

namespace App\Modules\Outlet\Services;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\OutletServiceArea;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OutletArchiveService
{
    public function __construct(
        private OutletLifecycleService $lifecycle
    ) {}

    public function outlet(
        Hotel $hotel,
        Outlet $outlet,
        User $actor
    ): void {
        DB::transaction(function () use ($hotel, $outlet, $actor) {
            $outlet = $this->lifecycle->lockOutlet($hotel, $outlet);

            $this->ensureInactive($outlet);

            if ($outlet->operational_status !== 'closed') {
                throw ValidationException::withMessages([
                    'outlet' => 'Close this outlet before archiving.',
                ]);
            }

            $this->ensureNoReferences(
                $outlet,
                'outlet_id',
                ['outlet_operating_hours']
            );

            $this->archive($outlet, $actor, 'outlet.archived');
        });
    }

    public function area(
        Hotel $hotel,
        Outlet $outlet,
        OutletServiceArea $area,
        User $actor
    ): void {
        DB::transaction(function () use ($hotel, $outlet, $area, $actor) {
            $outlet = $this->lifecycle->lockOutlet($hotel, $outlet);

            $area = $outlet->serviceAreas()
                ->lockForUpdate()
                ->findOrFail($area->id);

            $this->ensureInactive($area);

            $this->ensureNoReferences(
                $area,
                'service_area_id',
                [],
                ['area_id', 'outlet_service_area_id']
            );

            $this->archive($area, $actor, 'outlet.area.archived');
        });
    }

    public function station(
        Hotel $hotel,
        Outlet $outlet,
        OutletPreparationStation $station,
        User $actor
    ): void {
        DB::transaction(function () use ($hotel, $outlet, $station, $actor) {
            $outlet = $this->lifecycle->lockOutlet($hotel, $outlet);

            $station = $outlet->preparationStations()
                ->lockForUpdate()
                ->findOrFail($station->id);

            $this->ensureInactive($station);

            $this->ensureNoReferences(
                $station,
                'station_id',
                [],
                ['preparation_station_id', 'outlet_preparation_station_id']
            );

            $this->archive($station, $actor, 'outlet.station.archived');
        });
    }

    private function ensureInactive(Model $record): void
    {
        if ($record->status !== 'inactive') {
            throw ValidationException::withMessages([
                'status' => 'Deactivate this record before archiving.',
            ]);
        }
    }

    private function ensureNoReferences(
        Model $record,
        string $column,
        array $excluded = [],
        array $additionalColumns = []
    ): void {
        foreach (Schema::getTables() as $definition) {
            $table = $definition['name'];

            if (
                $table === $record->getTable() ||
                in_array($table, $excluded, true)
            ) {
                continue;
            }

            $columns = [];

            foreach (Schema::getForeignKeys($table) as $foreign) {
                if ($foreign['foreign_table'] !== $record->getTable()) {
                    continue;
                }

                foreach ($foreign['foreign_columns'] as $index => $key) {
                    if ($key === $record->getKeyName()) {
                        $columns[] = $foreign['columns'][$index];
                    }
                }
            }

            // Also protect conventional references not declared
            // as database foreign keys.
            foreach (array_merge([$column], $additionalColumns) as $candidate) {
                if (Schema::hasColumn($table, $candidate)) {
                    $columns[] = $candidate;
                }
            }

            foreach (array_unique($columns) as $reference) {
                if (
                    DB::table($table)
                        ->where($reference, $record->getKey())
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'archive' => 'This record has dependent data and cannot be archived safely.',
                    ]);
                }
            }
        }
    }

    private function archive(
        Model $record,
        User $actor,
        string $action
    ): void {
        $publicId = (string) $record->public_id;

        $record->delete();

        ModuleOneAudit::record(
            $actor,
            $action,
            $publicId
        );
    }
}
