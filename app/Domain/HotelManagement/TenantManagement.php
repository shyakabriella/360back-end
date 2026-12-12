<?php

namespace App\Domain\HotelManagement;

use App\Models\Hotel;
use App\Models\HotelMembership;
use App\Models\HotelSetting;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TenantManagement
{
    public function __construct(private TenantAccess $access) {}

    public function registerOrganization(User $actor, array $attributes): Organization
    {
        Gate::forUser($actor)->authorize('create', Organization::class);

        return DB::transaction(function () use ($actor, $attributes): Organization {
            $organization = Organization::query()->create($attributes)->refresh();
            ModuleOneAudit::record($actor, 'organization.created', $organization->public_id);

            return $organization;
        }, 3);
    }

    public function updateOrganization(User $actor, Organization $organization, string $action, array $attributes = []): Organization
    {
        return $this->inOrganization($organization, function (Organization $organization) use ($actor, $action, $attributes): Organization {
            Gate::forUser($actor)->authorize('manage', [$organization, "organizations.{$action}"]);

            if ($action === 'update') {
                if (($attributes['type'] ?? null) === 'independent' && $organization->hotels()->withTrashed()->count() > 1) {
                    throw ValidationException::withMessages(['type' => 'An independent organization can have one property.']);
                }
                $organization->fill($attributes);
            } else {
                $organization->status = $action === 'activate' ? 'active' : 'suspended';
            }

            $organization->save();
            ModuleOneAudit::record($actor, "organization.{$action}", $organization->public_id);

            return $organization;
        });
    }

    public function registerHotel(User $actor, Organization $organization, array $attributes): Hotel
    {
        return $this->inOrganization($organization, function (Organization $organization) use ($actor, $attributes): Hotel {
            Gate::forUser($actor)->authorize('manage', [$organization, 'hotels.create']);
            if ($organization->type === 'independent' && $organization->hotels()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['organization' => 'An independent organization can have one property.']);
            }

            $this->ensureUniqueCode($organization, $attributes['code']);
            $hotel = $organization->hotels()->create($attributes)->refresh();
            $hotel->settings()->create();
            ModuleOneAudit::record($actor, 'hotel.created', $hotel->public_id);

            return $hotel->setRelation('organization', $organization);
        });
    }

    public function updateHotel(User $actor, Hotel $hotel, string $action, array $attributes = []): Hotel
    {
        return $this->inHotel($hotel, function (Hotel $hotel) use ($actor, $action, $attributes): Hotel {
            Gate::forUser($actor)->authorize('manage', [$hotel, "hotels.{$action}"]);
            if (in_array($action, ['activate', 'restore'], true)) {
                abort_if($hotel->organization->status !== 'active', 403, 'The organization is suspended.');
            }

            match ($action) {
                'delete' => $hotel->delete(),
                'restore' => $hotel->restore(),
                'activate', 'suspend' => $hotel->forceFill(['status' => $action === 'activate' ? 'active' : 'suspended'])->save(),
                'update' => $this->saveHotelProfile($hotel, $attributes),
            };
            ModuleOneAudit::record($actor, "hotel.{$action}", $hotel->public_id);

            return $hotel;
        });
    }

    public function updateSettings(User $actor, Hotel $hotel, array $attributes): HotelSetting
    {
        return $this->inHotel($hotel, function (Hotel $hotel) use ($actor, $attributes): HotelSetting {
            Gate::forUser($actor)->authorize('manage', [$hotel, 'hotels.settings.update']);
            if (Arr::hasAny($attributes, ['currency', 'timezone', 'language'])) {
                Gate::forUser($actor)->authorize('settings.general.update', $hotel);
            }
            if (Arr::hasAny($attributes, ['tax_rate', 'service_charge_rate', 'operations.prices_include_tax'])) {
                Gate::forUser($actor)->authorize('settings.billing.update', $hotel);
            }
            $settings = $hotel->settings()->firstOrFail();
            if (isset($attributes['operations'])) {
                $attributes['operations'] = array_replace($settings->operations ?? [], $attributes['operations']);
            }
            $settings->update($attributes);
            ModuleOneAudit::record($actor, 'hotel.settings.updated', $hotel->public_id);

            return $settings;
        });
    }

    public function changeMembership(
        User $actor,
        Organization|Hotel $tenant,
        string $action,
        array $attributes = [],
        ?string $memberId = null,
    ): OrganizationMembership|HotelMembership {
        $operation = function (Organization|Hotel $tenant) use ($actor, $action, $attributes, $memberId): OrganizationMembership|HotelMembership {
            $hotel = $tenant instanceof Hotel ? $tenant : null;
            $organization = $hotel?->organization ?? $tenant;
            $prefix = $hotel === null ? 'organizations' : 'hotels';
            Gate::forUser($actor)->authorize('manage', [$tenant, "{$prefix}.members.{$action}"]);

            $members = $tenant->members();
            if ($memberId !== null) {
                $member = $members->where('public_id', $memberId)->firstOrFail();
                $targetId = $member->user_id;
            } elseif ($hotel !== null) {
                $targetId = $organization->members()->where('public_id', $attributes['organization_member'])
                    ->where('status', 'active')->firstOrFail()->user_id;
            } else {
                // Account discovery and initial organization enrollment are platform operations.
                abort_unless($this->access->platform($actor, 'organizations.members.assign'), 403);
                $targets = User::query()->whereRaw('LOWER(email) = ?', [strtolower($attributes['email'])])->limit(2)->pluck('id');
                if ($targets->count() !== 1) {
                    throw ValidationException::withMessages(['email' => 'The account is unavailable for membership.']);
                }
                $targetId = $targets->first();
            }
            abort_if((int) $targetId === (int) $actor->getKey(), 403, 'You cannot manage your own membership.');

            if ($memberId === null) {
                $member = (clone $members)->where('user_id', $targetId)->first();
                abort_if($member?->status === 'active', 409, 'The user is already an active member.');
            }

            $scope = $hotel === null ? 'organization' : 'hotel';
            $grants = UserRole::query()->where('user_id', $targetId)->where('organization_id', $organization->getKey());
            if ($hotel !== null) {
                $grants->where('hotel_id', $hotel->getKey());
            }
            $affected = (clone $grants)->with('role.permissions')->get();
            $actorPermissions = $this->access->permissions($actor, $organization, $hotel);
            foreach ($affected as $grant) {
                abort_unless($grant->role->permissions->pluck('slug')->diff($actorPermissions)->isEmpty(), 403);
            }

            if ($action === 'remove') {
                $grants->delete();
                $properties = $hotel === null
                    ? $organization->hotels()->withTrashed()->orderBy('id')->lockForUpdate()->pluck('id')
                    : collect([$hotel->getKey()]);
                $this->revokeOperationalAssignments($properties->all(), $targetId);
                if ($hotel === null) {
                    HotelMembership::query()->where('organization_id', $organization->getKey())->where('user_id', $targetId)
                        ->update(['status' => 'inactive']);
                }
                $member->forceFill(['status' => 'inactive'])->save();
            } else {
                if (! User::query()->whereKey($targetId)->where('status', 'active')->exists()) {
                    $field = $memberId !== null ? 'member' : ($hotel === null ? 'email' : 'organization_member');
                    throw ValidationException::withMessages([$field => 'The account is unavailable for membership.']);
                }

                if ($attributes['roles'] !== [] || $affected->contains(fn (UserRole $grant) => $grant->hotel_id === $hotel?->getKey())) {
                    Gate::forUser($actor)->authorize('manage', [$tenant, 'roles.assign']);
                }
                if ($hotel !== null) {
                    abort_unless($organization->members()->where('user_id', $targetId)->where('status', 'active')->exists(), 404);
                }
                $roles = Role::query()->with('permissions')->whereIn('public_id', $attributes['roles'])
                    ->where('status', 'active')->get();
                abort_unless($roles->count() === count($attributes['roles'])
                    && $roles->every(fn (Role $role) => $this->access->delegable($role, $actorPermissions, $scope, $hotel)), 403);
                $member ??= $tenant->members()->make();
                $member->forceFill(['user_id' => $targetId, 'organization_id' => $organization->getKey(), 'status' => 'active'])->save();

                (clone $grants)->where('hotel_id', $hotel?->getKey())->delete();
                foreach ($roles as $role) {
                    $role->assignments()->forceCreate([
                        'user_id' => $targetId, 'organization_id' => $organization->getKey(), 'hotel_id' => $hotel?->getKey(),
                    ]);
                }
            }

            ModuleOneAudit::record($actor, "{$prefix}.members.{$action}", $tenant->public_id, [
                'member' => $member->public_id, 'roles' => $attributes['roles'] ?? [],
            ]);

            return $member->load('user');
        };

        return $tenant instanceof Hotel ? $this->inHotel($tenant, $operation) : $this->inOrganization($tenant, $operation);
    }

    public const CUSTOM_ROLE_PERMISSIONS = [
        'hotels.view',
        'hotels.update',
        'hotels.settings.view',
        'hotels.settings.update',
        'hotels.members.view',
        'roles.view',
        'permissions.view',
    ];

    public function assignableHotelRolePermissions(
        User $actor,
        Hotel $hotel
    ): array {
        if (
            ! $this->access->hotel(
                $actor,
                $hotel,
                'permissions.assign'
            )->allowed()
        ) {
            return [];
        }

        return $this->access
            ->permissions($actor, $hotel->organization, $hotel)
            ->intersect(self::CUSTOM_ROLE_PERMISSIONS)
            ->sort()
            ->values()
            ->all();
    }

    public function saveHotelRole(User $actor, Hotel $hotel, array $attributes, ?Role $role = null): Role
    {
        return $this->inHotel($hotel, function (Hotel $hotel) use ($actor, $attributes, $role): Role {
            Gate::forUser($actor)->authorize('manage', [$hotel, $role === null ? 'roles.create' : 'roles.update']);
            if ($role !== null) {
                $role = $hotel->roles()->with('permissions')->whereKey($role->getKey())->firstOrFail();
            }

            $held = $this->access->permissions($actor, $hotel->organization, $hotel);
            abort_if($role !== null && $role->permissions->pluck('slug')->diff($held)->isNotEmpty(), 403);
            $permissions = null;
            if (array_key_exists('permissions', $attributes)) {
                Gate::forUser($actor)->authorize('manage', [$hotel, 'permissions.assign']);
                $allowed = self::CUSTOM_ROLE_PERMISSIONS;
                $permissions = Permission::query()->whereIn('slug', $attributes['permissions'])->get();
                abort_unless($permissions->count() === count($attributes['permissions'])
                    && $permissions->pluck('slug')->diff($held->intersect($allowed))->isEmpty(), 403);
            }
            if (isset($attributes['slug']) && $hotel->roles()->where('slug', $attributes['slug'])->exists()) {
                throw ValidationException::withMessages(['slug' => 'This hotel already has a role with that slug.']);
            }

            $auditAction = $role === null ? 'hotel.role.created' : 'hotel.role.updated';
            $role ??= $hotel->roles()->make()->forceFill(['scope' => 'hotel']);
            $role->forceFill(Arr::only($attributes, ['name', 'slug', 'description', 'status']))->save();
            if ($permissions !== null) {
                $role->permissions()->sync($permissions->modelKeys());
            }
            ModuleOneAudit::record($actor, $auditAction, $hotel->public_id, ['role' => $role->public_id]);

            return $role->refresh()->load('permissions');
        });
    }

    private function revokeOperationalAssignments(array $hotelIds, int $userId): void
    {
        $departments = DB::table('departments')->whereIn('hotel_id', $hotelIds)->select('id');
        $outlets = DB::table('outlets')->whereIn('hotel_id', $hotelIds)->select('id');
        $ended = ['status' => 'inactive', 'ended_at' => now(), 'updated_at' => now()];

        foreach (['department_managers', 'department_memberships'] as $table) {
            DB::table($table)->where('user_id', $userId)->where('status', 'active')
                ->whereIn('department_id', clone $departments)->update($ended);
        }

        DB::table('outlet_memberships')->where('user_id', $userId)->where('status', 'active')
            ->whereIn('outlet_id', $outlets)->update($ended);
    }

    private function saveHotelProfile(Hotel $hotel, array $attributes): void
    {
        if (isset($attributes['code'])) {
            $this->ensureUniqueCode($hotel->organization, $attributes['code'], $hotel);
        }

        $hotel->update($attributes);
    }

    private function ensureUniqueCode(Organization $organization, string $code, ?Hotel $hotel = null): void
    {
        $matching = $organization->hotels()->withTrashed()->where('code', $code);
        if ($hotel !== null) {
            $matching->whereKeyNot($hotel->getKey());
        }

        if ($matching->exists()) {
            throw ValidationException::withMessages(['code' => 'This organization already has a property with that code.']);
        }
    }

    private function inOrganization(Organization $organization, Closure $operation): mixed
    {
        return DB::transaction(fn () => $operation(Organization::query()->lockForUpdate()->findOrFail($organization->getKey())), 3);
    }

    private function inHotel(Hotel $hotel, Closure $operation): mixed
    {
        return $this->inOrganization($hotel->organization, function (Organization $organization) use ($hotel, $operation): mixed {
            $hotel = $organization->hotels()->withTrashed()->lockForUpdate()->findOrFail($hotel->getKey());

            return $operation($hotel->setRelation('organization', $organization));
        });
    }
}
