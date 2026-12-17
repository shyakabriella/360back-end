<?php

namespace App\Domain\HotelManagement;

use App\Models\Hotel;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Modules\Business\Services\BusinessModuleAccess;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TenantAccess
{
    private function grants(User $user): Query
    {
        return DB::table('user_roles as grants')
            ->join('roles', 'roles.id', '=', 'grants.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('grants.user_id', $user->getKey())
            ->where('roles.status', 'active')
            ->where(function (Query $query): void {
                $query->where('roles.scope', 'platform')
                    ->orWhereExists(function (Query $organization): void {
                        $organization->selectRaw('1')->from('organization_memberships as membership')
                            ->whereColumn('membership.organization_id', 'grants.organization_id')
                            ->whereColumn('membership.user_id', 'grants.user_id')
                            ->where('membership.status', 'active')
                            ->where(function (Query $scope): void {
                                $scope->where('roles.scope', 'organization')
                                    ->orWhereExists(function (Query $hotel): void {
                                        $hotel->selectRaw('1')->from('hotel_memberships as property_membership')
                                            ->whereColumn('property_membership.organization_id', 'grants.organization_id')
                                            ->whereColumn('property_membership.hotel_id', 'grants.hotel_id')
                                            ->whereColumn('property_membership.user_id', 'grants.user_id')
                                            ->where('property_membership.status', 'active');
                                    });
                            });
                    });
            });
    }

    public function accountRoles(User $user): string
    {
        return $this->grants($user)->distinct()->orderBy('roles.name')->pluck('roles.name')->implode(', ');
    }

    private function platformGrant(Query $query): void
    {
        $query->where('roles.scope', 'platform')->whereNull('grants.organization_id')->whereNull('grants.hotel_id');
    }

    public function platform(User $user, string $permission): bool
    {
        return $this->platformGrants($user)->where('permissions.slug', $permission)->exists();
    }

    public function hasPlatformGrant(User $user): bool
    {
        return $this->platformGrants($user)->exists();
    }

    private function platformGrants(User $user): Query
    {
        $grants = $this->grants($user);
        $this->platformGrant($grants);

        return $grants;
    }

    /** @return array{view_organizations: bool, create_organizations: bool, view_hotels: bool, create_hotels: bool, view_platform_roles: bool, view_platform_permissions: bool} */
    public function navigationCapabilities(User $user): array
    {
        $platform = $this->platformGrants($user)->pluck('permissions.slug');
        $organizations = $this->visibleOrganizations(Organization::query(), $user);
        $canCreateHotels = ($platform->contains('organizations.view') && $platform->contains('hotels.create'))
            || (clone $organizations)->where('organizations.status', 'active')
                ->whereIn('organizations.id', $this->grants($user)->where('roles.scope', 'organization')
                    ->where('permissions.slug', 'hotels.create')->select('grants.organization_id'))
                ->exists();

        return [
            'view_organizations' => $platform->contains('organizations.view') || $organizations->exists(),
            'create_organizations' => $platform->contains('organizations.create'),
            'view_hotels' => $platform->contains('hotels.view') || $this->visibleHotels(Hotel::query(), $user)->exists(),
            'create_hotels' => $canCreateHotels,
            'view_departments' => $this->anyActiveHotel($user, 'departments.view'),
            'view_outlets' => $this->anyActiveHotel($user, 'outlets.view'),
            'view_tables' => $this->anyActiveHotel($user, 'tables.view'),
            'view_qr_codes' => $this->anyActiveHotel($user, 'qr-codes.view'),
            'view_customer_sessions' => $this->anyActiveHotel($user, 'customer-sessions.view'),
            'view_menu' => $this->anyActiveHotel($user, 'menus.view'),
            'view_service_requests' => $this->anyActiveHotel($user, 'service-requests.view'),
            'view_platform_roles' => $platform->contains('roles.view'),
            'view_platform_permissions' => $platform->contains('permissions.view'),
        ];
    }

    public function anyActiveHotel(User $user, string $permission): bool
    {
        if ($this->platform($user, $permission)) {
            return true;
        }

        $grants = $this->grants($user)->where('permissions.slug', $permission);

        return $this->discoverableHotels($user)->where(function (Builder $hotels) use ($grants): void {
            $hotels->whereIn('hotels.organization_id', (clone $grants)->where('roles.scope', 'organization')->select('grants.organization_id'))
                ->orWhereIn('hotels.id', (clone $grants)->where('roles.scope', 'hotel')->select('grants.hotel_id'));
        })->exists();
    }

    public function discoverableHotels(User $user): Builder
    {
        return $this->visibleHotels(Hotel::query()->with('organization'), $user)
            ->where('hotels.status', 'active')
            ->whereHas('organization', fn (Builder $query) => $query->where('status', 'active'));
    }

    public function roleSummaries(User $user, Hotel $hotel): Collection
    {
        return $this->grants($user)
            ->where(function (Query $scope) use ($hotel): void {
                $this->platformGrant($scope);
                $scope->orWhere(function (Query $tenant) use ($hotel): void {
                    $tenant->where('grants.organization_id', $hotel->organization_id)
                        ->where(fn (Query $scope) => $scope->where('roles.scope', 'organization')
                            ->orWhere('grants.hotel_id', $hotel->getKey()));
                });
            })
            ->select(['roles.public_id as id', 'roles.slug', 'roles.name', 'roles.scope'])
            ->distinct()->orderBy('roles.slug')->get();
    }

    public function visibleOrganizations(Builder $query, User $user): Builder
    {
        if ($this->platform($user, 'organizations.view')) {
            return $query;
        }

        return $query->where('organizations.status', 'active')
            ->whereIn('organizations.id', $this->grants($user)->where('roles.scope', 'organization')
                ->where('permissions.slug', 'organizations.view')->select('grants.organization_id'));
    }

    public function visibleHotels(Builder $query, User $user): Builder
    {
        if ($this->platform($user, 'hotels.view')) {
            return $query;
        }

        $grants = $this->grants($user)->where('permissions.slug', 'hotels.view');

        return $query->whereHas('organization', fn (Builder $organization) => $organization->where('status', 'active'))
            ->where(function (Builder $properties) use ($grants): void {
                $properties->whereIn('hotels.organization_id', (clone $grants)->where('roles.scope', 'organization')->select('grants.organization_id'))
                    ->orWhere(function (Builder $active) use ($grants): void {
                        $active->where('hotels.status', 'active')
                            ->whereIn('hotels.id', (clone $grants)->where('roles.scope', 'hotel')->select('grants.hotel_id'));
                    });
            });
    }

    /** @return Collection<int, string> */
    public function permissions(User $user, Organization $organization, ?Hotel $hotel = null, bool $allowInactiveHotel = false): Collection
    {
        $permissions = $this->grants($user)->where(function (Query $scope) use ($organization, $hotel, $allowInactiveHotel): void {
            $this->platformGrant($scope);
            if ($organization->status !== 'active') {
                return;
            }

            $scope->orWhere(function (Query $tenant) use ($organization, $hotel, $allowInactiveHotel): void {
                $tenant->where('grants.organization_id', $organization->getKey())
                    ->where(function (Query $scope) use ($hotel, $allowInactiveHotel): void {
                        if ($hotel === null || ($allowInactiveHotel || ($hotel->status === 'active' && ! $hotel->trashed()))) {
                            $scope->where('roles.scope', 'organization');
                            if ($hotel !== null && $hotel->status === 'active' && ! $hotel->trashed()) {
                                $scope->orWhere(fn (Query $property) => $property->where('roles.scope', 'hotel')
                                    ->where('grants.hotel_id', $hotel->getKey()));
                            }
                        } else {
                            $scope->whereRaw('1 = 0');
                        }
                    });
            });
        })->distinct()->pluck('permissions.slug');

        if ($this->hasPlatformGrant($user)) {
            return $permissions;
        }

        return app(
            BusinessModuleAccess::class
        )->filterPermissions(
            $organization->getKey(),
            $permissions
        );

    }

    public function organization(User $user, Organization $organization, string $permission): Response
    {
        if (! $this->visibleOrganizations(Organization::query(), $user)->whereKey($organization->getKey())->exists()) {
            return Response::denyAsNotFound();
        }

        return $this->permissions($user, $organization)->contains($permission)
            ? Response::allow() : Response::deny();
    }

    public function hotel(User $user, Hotel $hotel, string $permission, bool $lifecycle = false): Response
    {
        $visible = $this->visibleHotels(Hotel::query()->withTrashed(), $user)->whereKey($hotel->getKey())->exists();
        if (! $visible || ($hotel->trashed() && $permission !== 'hotels.restore')) {
            return Response::denyAsNotFound();
        }

        if (! $lifecycle && $permission !== 'hotels.view'
            && ($hotel->status !== 'active' || $hotel->organization->status !== 'active')) {
            return Response::deny('The property is suspended.');
        }

        return $this->permissions($user, $hotel->organization, $hotel, $lifecycle || $permission === 'hotels.view')->contains($permission)
            ? Response::allow() : Response::deny();
    }

    public function delegable(Role $role, Collection $permissions, string $scope, ?Hotel $hotel): bool
    {
        return $role->scope === $scope
            && ($role->hotel_id === null || $role->hotel_id === $hotel?->getKey())
            && $role->permissions->pluck('slug')->diff($permissions)->isEmpty();
    }
}
