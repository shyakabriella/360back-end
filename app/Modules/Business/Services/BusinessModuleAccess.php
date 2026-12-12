<?php

namespace App\Modules\Business\Services;

use App\Models\BusinessProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BusinessModuleAccess
{
    public function catalog(): array
    {
        $permissions = DB::table('permissions')
            ->pluck('slug');

        $catalog = [];

        foreach (config('irp_business.modules', []) as $key => $module) {
            $matching = $permissions->filter(
                fn ($permission) => Str::startsWith(
                    $permission,
                    $module['prefixes']
                )
            );

            if ($matching->isNotEmpty()) {
                $catalog[$key] = $module;
            }
        }

        return $catalog;
    }

    public function defaults(string $type): array
    {
        $catalog = array_keys($this->catalog());

        $defaults = config(
            'irp_business.module_defaults.'.$type,
            $catalog
        );

        return array_values(
            array_intersect($defaults, $catalog)
        );
    }

    public function enabled(BusinessProfile $business): array
    {
        $catalog = array_keys($this->catalog());

        return array_values(array_intersect(
            $business->enabled_modules
                ?? $this->defaults($business->business_type),
            $catalog
        ));
    }

    public function filterPermissions(
        int $organizationId,
        Collection $permissions
    ): Collection {
        // IRP isolated fixture compatibility.
        if (
            app()->environment('testing') &&
            config('database.default') === 'sqlite' &&
            config('database.connections.sqlite.database') === ':memory:' &&
            ! Schema::hasTable('business_profiles')
        ) {
            return $permissions;
        }

        $business = BusinessProfile::query()
            ->where('organization_id', $organizationId)
            ->first();

        // Existing businesses are not automatically restricted.
        if (! $business || $business->enabled_modules === null) {
            return $permissions;
        }

        $enabled = $this->enabled($business);

        $blocked = [];

        foreach (config('irp_business.modules', []) as $key => $module) {
            if (! in_array($key, $enabled, true)) {
                $blocked = array_merge(
                    $blocked,
                    $module['prefixes']
                );
            }
        }

        if ($blocked === []) {
            return $permissions;
        }

        return $permissions->reject(
            fn ($permission) => Str::startsWith(
                $permission,
                $blocked
            )
        )->values();
    }
}
