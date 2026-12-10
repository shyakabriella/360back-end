<?php

namespace App\Modules\Department\Services;

use App\Models\Department;
use App\Models\DepartmentTemplate;
use App\Models\Hotel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepartmentService
{
    public function create(
        Hotel $hotel,
        array $data
    ): Department {
        return DB::transaction(function () use ($hotel, $data) {
            Hotel::query()
                ->lockForUpdate()
                ->findOrFail($hotel->id);

            $code = strtoupper(trim($data['code']));
            $slug = Str::slug($data['name']);

            if ($slug === '') {
                throw ValidationException::withMessages([
                    'name' => 'A valid department name is required.',
                ]);
            }

            $exists = Department::withTrashed()
                ->forHotel($hotel->id)
                ->where(function ($query) use ($code, $slug) {
                    $query->where('code', $code)
                        ->orWhere('slug', $slug);
                })
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'code' => 'A department with this name or code already exists.',
                ]);
            }

            $parentId = null;

            if (! empty($data['parent_public_id'])) {
                $parent = Department::query()
                    ->forHotel($hotel->id)
                    ->active()
                    ->where('public_id', $data['parent_public_id'])
                    ->firstOrFail();

                $parentId = $parent->id;
            }

            $department = new Department([
                'name' => $data['name'],
                'code' => $code,
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'parent_id' => $parentId,
                'status' => 'active',
            ]);

            $department->hotel_id = $hotel->id;
            $department->save();

            return $department;
        });
    }

    public function initializeFromTemplates(
        Hotel $hotel,
        array $codes
    ): Collection {
        return DB::transaction(function () use ($hotel, $codes) {
            Hotel::query()
                ->lockForUpdate()
                ->findOrFail($hotel->id);

            $codes = array_values(array_unique($codes));

            $templates = DepartmentTemplate::query()
                ->where('is_active', true)
                ->whereIn('code', $codes)
                ->orderBy('sort_order')
                ->get();

            if ($templates->count() !== count($codes)) {
                throw ValidationException::withMessages([
                    'codes' => 'One or more department templates are invalid.',
                ]);
            }

            $departments = collect();

            foreach ($templates as $template) {
                $department = Department::withTrashed()
                    ->forHotel($hotel->id)
                    ->where('code', $template->code)
                    ->first();

                if ($department) {
                    if ($department->trashed()) {
                        throw ValidationException::withMessages([
                            'codes' => 'Restore the archived department before continuing.',
                        ]);
                    }

                    $departments->push($department);

                    continue;
                }

                $department = $this->create($hotel, [
                    'name' => $template->name,
                    'code' => $template->code,
                    'description' => $template->description,
                ]);

                $department->forceFill([
                    'department_template_id' => $template->id,
                    'sort_order' => $template->sort_order,
                ])->save();

                $departments->push($department);
            }

            return $departments;
        });
    }
}
