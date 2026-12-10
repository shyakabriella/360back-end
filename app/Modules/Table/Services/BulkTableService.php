<?php

namespace App\Modules\Table\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BulkTableService
{
    public function __construct(
        private TableService $tables
    ) {}

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        array $data
    ): Collection {
        $data = Validator::make($data, [
            'prefix' => [
                'required',
                'string',
                'max:10',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'name_prefix' => [
                'nullable', 'string', 'max:80',
            ],
            'quantity' => [
                'required', 'integer', 'min:1', 'max:100',
            ],
            'start_number' => [
                'sometimes', 'integer', 'min:1', 'max:99999',
            ],
            'capacity' => [
                'required', 'integer', 'min:1', 'max:100',
            ],
            'shape' => [
                'sometimes',
                Rule::in(array_keys(config('outlet_tables.shapes'))),
            ],
            'service_area_public_id' => [
                'nullable', 'ulid',
            ],
            'qr_ordering_enabled' => [
                'sometimes', 'boolean',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $data
        ) {
            $created = collect();

            $start = $data['start_number'] ?? 1;

            $prefix = strtoupper($data['prefix']);

            for ($i = 0; $i < $data['quantity']; $i++) {
                $number = $start + $i;

                $code = $prefix.str_pad(
                    (string) $number,
                    3,
                    '0',
                    STR_PAD_LEFT
                );

                $created->push(
                    $this->tables->create($hotel, $outlet, [
                        'name' => ($data['name_prefix'] ?? 'Table').' '.$number,
                        'code' => $code,
                        'capacity' => $data['capacity'],
                        'shape' => $data['shape'] ?? 'square',
                        'service_area_public_id' => $data['service_area_public_id'] ?? null,
                        'qr_ordering_enabled' => $data['qr_ordering_enabled'] ?? true,
                        'sort_order' => $number,
                    ])
                );
            }

            return $created;
        });
    }
}
