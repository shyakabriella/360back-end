<?php

namespace App\Modules\Business\Services;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\BusinessProfile;
use App\Models\Hotel;
use App\Models\Organization;
use App\Models\User;

class BusinessWorkspaceService
{
    public function resolve(User $user): array
    {
        $result = [
            'type' => 'restricted',
            'requires_password_change' => (bool) $user->must_change_password,
            'requires_onboarding' => false,
            'pending_businesses' => [],
            'businesses' => [],
            'next_action' => 'unavailable',
        ];

        if (! $user->isActive()) {
            return $result;
        }

        if ($user->must_change_password) {
            $result['next_action'] = 'change_password';

            return $result;
        }

        if (! $user->tokenCan('*')) {
            return $result;
        }

        $access = app(TenantAccess::class);

        if ($access->hasPlatformGrant($user)) {
            $result['type'] = 'platform';
            $result['next_action'] = 'platform_dashboard';

            return $result;
        }

        $pending = app(BusinessOnboardingAccess::class)
            ->pendingBusinesses($user);

        $organizations = $access->visibleOrganizations(
            Organization::query(),
            $user
        )->where('organizations.status', 'active');

        $businesses = $organizations
            ->select([
                'organizations.id',
                'organizations.public_id',
                'organizations.name',
            ])
            ->orderBy('organizations.name')
            ->get();

        $profiles = BusinessProfile::query()
            ->whereIn(
                'organization_id',
                $businesses->pluck('id')
            )
            ->get()
            ->keyBy('organization_id');

        $result['type'] = 'business';
        $result['requires_onboarding'] = $pending !== [];
        $result['pending_businesses'] = $pending;

        $result['businesses'] = $businesses->map(
            function ($organization) use ($profiles, $user, $access) {
                $profile = $profiles->get($organization->id);

                return [
                    'id' => $profile?->public_id,
                    'organization_id' => $organization->public_id,
                    'name' => $profile?->display_name
                        ?? $organization->name,
                    'business_type' => $profile?->business_type,
                    'business_reference' => $profile?->business_reference,
                    'onboarding_status' => $profile?->onboarding_status
                        ?? 'existing_business',
                    'has_logo' => $profile?->logo_path !== null,
                    'enabled_modules' => $profile
                        ? app(BusinessModuleAccess::class)
                            ->enabled($profile)
                        : null,

                    'primary_color' => $profile?->primary_color
                        ?? '#575bd5',
                    'locations_count' => $access->visibleHotels(
                        Hotel::query(),
                        $user
                    )
                        ->where(
                            'hotels.organization_id',
                            $organization->id
                        )
                        ->where('hotels.status', 'active')
                        ->count(),
                ];
            }
        )->values()->all();

        $result['next_action'] = match (true) {
            $result['requires_onboarding'] => 'complete_business_profile',
            count($result['businesses']) === 0 => 'no_business_access',
            count($result['businesses']) > 1 => 'select_business',
            default => 'business_dashboard',
        };

        return $result;
    }
}
