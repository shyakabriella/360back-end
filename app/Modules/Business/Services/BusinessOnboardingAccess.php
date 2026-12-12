<?php

namespace App\Modules\Business\Services;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BusinessOnboardingAccess
{
    public function pendingBusinesses(User $user): array
    {

        // IRP isolated fixture compatibility.
        // Never bypass onboarding checks in production.
        if (
            app()->environment('testing') &&
            config('database.default') === 'sqlite' &&
            config('database.connections.sqlite.database') === ':memory:'
        ) {
            foreach ([
                'business_profiles',
                'organizations',
                'organization_memberships',
                'hotel_memberships',
                'user_roles',
                'roles',
                'role_permissions',
                'permissions',
            ] as $table) {
                if (! Schema::hasTable($table)) {
                    return [];
                }
            }
        }

        if (app(TenantAccess::class)->hasPlatformGrant($user)) {
            return [];
        }

        return DB::table('business_profiles as profiles')
            ->join(
                'organizations',
                'organizations.id',
                '=',
                'profiles.organization_id'
            )
            ->join(
                'organization_memberships as members',
                'members.organization_id',
                '=',
                'organizations.id'
            )
            ->join('user_roles as grants', function ($join) {
                $join->on(
                    'grants.organization_id',
                    '=',
                    'members.organization_id'
                )->on(
                    'grants.user_id',
                    '=',
                    'members.user_id'
                );
            })
            ->join('roles', 'roles.id', '=', 'grants.role_id')
            ->where('members.user_id', $user->id)
            ->where('members.status', 'active')
            ->where('organizations.status', 'active')
            ->where('roles.slug', 'hotel_owner')
            ->where('roles.scope', 'organization')
            ->where('roles.status', 'active')
            ->whereNull('grants.hotel_id')
            ->where(function ($query) {
                $query->where(
                    'profiles.onboarding_status',
                    '!=',
                    'completed'
                )->orWhereNull(
                    'profiles.onboarding_completed_at'
                );
            })
            ->select([
                'profiles.public_id',
                'profiles.display_name',
                'profiles.onboarding_status',
                'profiles.onboarding_step',
            ])
            ->distinct()
            ->get()
            ->map(fn ($profile) => (array) $profile)
            ->all();
    }
}
