<?php

namespace App\Modules\Outlet\Services;

use App\Models\Department;
use App\Models\Hotel;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OutletLifecycleService
{
    public function update(
        Hotel $hotel,
        Outlet $outlet,
        array $data
    ): Outlet {
        $data = Validator::make($data, [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'code' => [
                'sometimes', 'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'type' => [
                'sometimes',
                Rule::in(array_keys(config('outlets.types'))),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'department_public_id' => ['nullable', 'ulid'],
            'seating_capacity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'dine_in_enabled' => ['sometimes', 'boolean'],
            'takeaway_enabled' => ['sometimes', 'boolean'],
            'delivery_enabled' => ['sometimes', 'boolean'],
            'qr_ordering_enabled' => ['sometimes', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($hotel, $outlet, $data) {
            $outlet = $this->lockOutlet($hotel, $outlet);

            $name = $data['name'] ?? $outlet->name;
            $code = strtoupper($data['code'] ?? $outlet->code);
            $slug = Str::slug($name);

            if ($slug === '') {
                throw ValidationException::withMessages([
                    'name' => 'A valid outlet name is required.',
                ]);
            }

            $duplicate = Outlet::withTrashed()
                ->forHotel($hotel->id)
                ->where('id', '!=', $outlet->id)
                ->where(function ($query) use ($code, $slug) {
                    $query->where('code', $code)
                        ->orWhere('slug', $slug);
                })
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'Outlet name or code already exists.',
                ]);
            }

            if (array_key_exists('department_public_id', $data)) {
                $outlet->department_id = $data['department_public_id']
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

            $outlet->fill(array_merge($data, [
                'name' => $name,
                'code' => $code,
                'slug' => $slug,
            ]));

            $outlet->save();

            return $outlet->fresh();
        });
    }

    public function activate(
        Hotel $hotel,
        Outlet $outlet
    ): Outlet {
        return DB::transaction(function () use ($hotel, $outlet) {
            $outlet = $this->lockOutlet($hotel, $outlet);

            if ($outlet->status !== 'active') {
                $outlet->update([
                    'status' => 'active',
                    'operational_status' => 'closed',
                ]);
            }

            return $outlet->fresh();
        });
    }

    public function deactivate(
        Hotel $hotel,
        Outlet $outlet
    ): Outlet {
        return DB::transaction(function () use ($hotel, $outlet) {
            $outlet = $this->lockOutlet($hotel, $outlet);

            $outlet->update([
                'status' => 'inactive',
                'operational_status' => 'closed',
            ]);

            return $outlet->fresh();
        });
    }

    public function open(
        Hotel $hotel,
        Outlet $outlet
    ): Outlet {
        return DB::transaction(function () use ($hotel, $outlet) {
            $outlet = $this->lockOutlet($hotel, $outlet);

            if (! $outlet->isActive()) {
                throw ValidationException::withMessages([
                    'outlet' => 'Inactive outlets cannot be opened.',
                ]);
            }

            if ($outlet->department_id &&
                ! $outlet->department()->active()->exists()) {
                throw ValidationException::withMessages([
                    'outlet' => 'The assigned department is inactive.',
                ]);
            }

            $outlet->update([
                'operational_status' => 'open',
            ]);

            return $outlet->fresh();
        });
    }

    public function close(
        Hotel $hotel,
        Outlet $outlet,
        bool $temporary = false
    ): Outlet {
        return DB::transaction(function () use (
            $hotel, $outlet, $temporary
        ) {
            $outlet = $this->lockOutlet($hotel, $outlet);

            $outlet->update([
                'operational_status' => $temporary && $outlet->isActive()
                    ? 'temporarily_closed'
                    : 'closed',
            ]);

            return $outlet->fresh();
        });
    }

    public function lockOutlet(
        Hotel $hotel,
        Outlet $outlet
    ): Outlet {
        Hotel::query()
            ->lockForUpdate()
            ->findOrFail($hotel->id);

        return Outlet::query()
            ->forHotel($hotel->id)
            ->lockForUpdate()
            ->findOrFail($outlet->id);
    }
}
