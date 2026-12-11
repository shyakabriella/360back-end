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

class OutletService
{
    public function create(
        Hotel $hotel,
        array $data
    ): Outlet {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'type' => [
                'required',
                Rule::in(array_keys(config('outlets.types'))),
            ],
            'department_public_id' => ['nullable', 'ulid'],
            'description' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'seating_capacity' => [
                'nullable', 'integer', 'min:0', 'max:100000',
            ],
            'dine_in_enabled' => ['sometimes', 'boolean'],
            'takeaway_enabled' => ['sometimes', 'boolean'],
            'delivery_enabled' => ['sometimes', 'boolean'],
            'qr_ordering_enabled' => ['sometimes', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($hotel, $data) {
            $hotel = Hotel::query()
                ->lockForUpdate()
                ->findOrFail($hotel->id);

            $code = strtoupper(trim($data['code']));

            $slug = Str::slug($data['name']);

            if ($slug === '') {
                throw ValidationException::withMessages([
                    'name' => 'A valid outlet name is required.',
                ]);
            }

            $duplicate = Outlet::withTrashed()
                ->forHotel($hotel->id)
                ->where(function ($query) use ($code, $slug) {
                    $query->where('code', $code)
                        ->orWhere('slug', $slug);
                })
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'An outlet with this code or name already exists.',
                ]);
            }

            $departmentId = null;

            if (! empty($data['department_public_id'])) {
                $departmentId = Department::query()
                    ->forHotel($hotel->id)
                    ->active()
                    ->where(
                        'public_id',
                        $data['department_public_id']
                    )
                    ->firstOrFail()
                    ->id;
            }

            unset($data['department_public_id']);

            $outlet = new Outlet(array_merge($data, [
                'code' => $code,
                'slug' => $slug,
                'status' => 'active',
                'operational_status' => 'closed',
            ]));

            $outlet->hotel_id = $hotel->id;
            $outlet->department_id = $departmentId;

            $outlet->save();

            return $outlet->fresh();
        });
    }
}
