<?php

namespace App\Modules\Department\Services;

use App\Models\Department;
use App\Models\Hotel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepartmentLifecycleService
{
    public function update(
        Hotel $hotel,
        Department $department,
        array $data
    ): Department {
        return DB::transaction(function () use (
            $hotel, $department, $data
        ) {
            $this->lockHotel($hotel);

            $department = $this->resolveDepartment(
                $hotel,
                $department
            );

            $name = $data['name'] ?? $department->name;

            $code = strtoupper(trim(
                $data['code'] ?? $department->code
            ));

            $slug = Str::slug($name);

            if ($slug === '') {
                throw ValidationException::withMessages([
                    'name' => 'A valid department name is required.',
                ]);
            }

            $duplicate = Department::withTrashed()
                ->forHotel($hotel->id)
                ->where('id', '!=', $department->id)
                ->where(function ($query) use ($code, $slug) {
                    $query->where('code', $code)
                        ->orWhere('slug', $slug);
                })
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'Department name or code already exists.',
                ]);
            }

            if (array_key_exists('parent_public_id', $data)) {
                $department->parent_id = $this->resolveParent(
                    $hotel,
                    $department,
                    $data['parent_public_id']
                );
            }

            $department->name = $name;
            $department->code = $code;
            $department->slug = $slug;

            if (array_key_exists('description', $data)) {
                $department->description = $data['description'];
            }

            if (array_key_exists('sort_order', $data)) {
                $department->sort_order = $data['sort_order'];
            }

            $department->save();

            return $department->fresh();
        });
    }

    public function activate(
        Hotel $hotel,
        Department $department
    ): Department {
        return DB::transaction(function () use ($hotel, $department) {
            $this->lockHotel($hotel);

            $department = $this->resolveDepartment(
                $hotel,
                $department
            );

            if ($department->parent_id) {
                $parent = $department->parent()->first();

                if (! $parent || ! $parent->isActive()) {
                    throw ValidationException::withMessages([
                        'department' => 'Activate the parent department first.',
                    ]);
                }
            }

            $department->status = 'active';
            $department->save();

            return $department->fresh();
        });
    }

    public function deactivate(
        Hotel $hotel,
        Department $department
    ): Department {
        return DB::transaction(function () use ($hotel, $department) {
            $this->lockHotel($hotel);

            $department = $this->resolveDepartment(
                $hotel,
                $department
            );

            $this->ensureNoActiveDependencies($department);

            $department->status = 'inactive';
            $department->save();

            return $department->fresh();
        });
    }

    public function archive(
        Hotel $hotel,
        Department $department
    ): void {
        DB::transaction(function () use ($hotel, $department) {
            $this->lockHotel($hotel);

            $department = $this->resolveDepartment(
                $hotel,
                $department
            );

            $this->ensureNoActiveDependencies($department);

            if ($department->children()->exists()) {
                throw ValidationException::withMessages([
                    'department' => 'Remove or reassign child departments first.',
                ]);
            }

            $department->status = 'inactive';
            $department->save();

            $department->delete();
        });
    }

    private function lockHotel(Hotel $hotel): void
    {
        Hotel::query()
            ->lockForUpdate()
            ->findOrFail($hotel->id);
    }

    private function resolveDepartment(
        Hotel $hotel,
        Department $department
    ): Department {
        return Department::query()
            ->forHotel($hotel->id)
            ->lockForUpdate()
            ->findOrFail($department->id);
    }

    private function resolveParent(
        Hotel $hotel,
        Department $department,
        ?string $publicId
    ): ?int {
        if ($publicId === null) {
            return null;
        }

        $parent = Department::query()
            ->forHotel($hotel->id)
            ->active()
            ->where('public_id', $publicId)
            ->firstOrFail();

        $current = $parent;
        $visited = [];

        while ($current) {
            if (
                $current->id === $department->id ||
                isset($visited[$current->id])
            ) {
                throw ValidationException::withMessages([
                    'parent_public_id' => 'Circular department hierarchy is not allowed.',
                ]);
            }

            $visited[$current->id] = true;

            $current = $current->parent_id
                ? Department::query()
                    ->forHotel($hotel->id)
                    ->findOrFail($current->parent_id)
                : null;
        }

        return $parent->id;
    }

    private function ensureNoActiveDependencies(
        Department $department
    ): void {
        if ($department->children()->active()->exists()) {
            throw ValidationException::withMessages([
                'department' => 'Deactivate child departments first.',
            ]);
        }

        if (
            $department->memberships()
                ->where('status', 'active')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'department' => 'Remove active employee assignments first.',
            ]);
        }

        if (
            $department->managers()
                ->where('status', 'active')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'department' => 'Remove active manager assignments first.',
            ]);
        }
    }
}
