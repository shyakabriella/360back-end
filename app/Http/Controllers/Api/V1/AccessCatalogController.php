<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\HotelManagement\TenantAccess;
use App\Domain\HotelManagement\TenantManagement;
use App\Http\Requests\HotelManagement\HotelRoleRequest;
use App\Http\Requests\HotelManagement\IndexRequest;
use App\Http\Resources\HotelManagement\PermissionResource;
use App\Http\Resources\HotelManagement\RoleResource;
use App\Models\Hotel;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AccessCatalogController
{
    public function roles(IndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->authorizeCatalog($request, 'roles');

        $query = $this->scopeRoles(Role::query(), $tenant)
            ->with('permissions');

        $roles = $request->filter($query, ['status', 'scope'])
            ->paginate($request->integer('per_page', 20))
            ->appends($request->validated());

        $capabilities = [
            'can_create' => false,
            'assignable_permissions' => [],
        ];

        if ($tenant instanceof Hotel) {
            $actor = $request->user();
            $access = app(TenantAccess::class);

            $held = $access->permissions(
                $actor,
                $tenant->organization,
                $tenant
            );

            $canUpdate = $access
                ->hotel($actor, $tenant, 'roles.update')
                ->allowed();

            $capabilities = [
                'can_create' => $access
                    ->hotel($actor, $tenant, 'roles.create')
                    ->allowed(),
                'assignable_permissions' => app(TenantManagement::class)
                    ->assignableHotelRolePermissions($actor, $tenant),
            ];

            foreach ($roles->getCollection() as $role) {
                $role->setAttribute(
                    'can_update',
                    $canUpdate
                        && $role->hotel_id !== null
                        && (int) $role->hotel_id === (int) $tenant->getKey()
                        && $role->permissions->pluck('slug')
                            ->diff($held)->isEmpty()
                );
            }
        }

        return RoleResource::collection($roles)
            ->additional(['capabilities' => $capabilities]);
    }

    public function role(IndexRequest $request, string $role): RoleResource
    {
        return new RoleResource($this->visibleRoles($request)->with('permissions')->where('public_id', $role)->firstOrFail());
    }

    public function permissions(IndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->authorizeCatalog($request, 'permissions');
        $query = Permission::query();

        if ($tenant !== null) {
            $query->whereHas('roles', fn (Builder $roles) => $this->scopeRoles($roles, $tenant));
        }

        return PermissionResource::collection($request->filter($query, [], 'slug')
            ->paginate($request->integer('per_page', 20))->appends($request->validated()));
    }

    public function store(HotelRoleRequest $request, Hotel $hotel, TenantManagement $management): RoleResource
    {
        return new RoleResource($management->saveHotelRole($request->user(), $hotel, $request->validated()));
    }

    public function update(HotelRoleRequest $request, Hotel $hotel, Role $role, TenantManagement $management): RoleResource
    {
        return new RoleResource($management->saveHotelRole($request->user(), $hotel, $request->validated(), $role));
    }

    private function visibleRoles(IndexRequest $request): Builder
    {
        return $this->scopeRoles(Role::query(), $this->authorizeCatalog($request, 'roles'));
    }

    private function scopeRoles(Builder $query, Organization|Hotel|null $tenant): Builder
    {
        if ($tenant instanceof Hotel) {
            return $query->where('roles.scope', 'hotel')
                ->where(fn (Builder $roles) => $roles->whereNull('roles.hotel_id')->orWhere('roles.hotel_id', $tenant->getKey()));
        }

        $query->whereNull('roles.hotel_id');

        return $tenant instanceof Organization ? $query->where('roles.scope', 'organization') : $query;
    }

    private function authorizeCatalog(IndexRequest $request, string $catalog): Organization|Hotel|null
    {
        if ($id = $request->validated('hotel')) {
            $hotel = Hotel::query()->where('public_id', $id)->firstOrFail();
            Gate::authorize('manage', [$hotel, "{$catalog}.view"]);

            return $hotel;
        }
        if ($id = $request->validated('organization')) {
            $organization = Organization::query()->where('public_id', $id)->firstOrFail();
            Gate::authorize('manage', [$organization, "{$catalog}.view"]);

            return $organization;
        }

        Gate::authorize('viewAny', $catalog === 'roles' ? Role::class : Permission::class);

        return null;
    }
}
