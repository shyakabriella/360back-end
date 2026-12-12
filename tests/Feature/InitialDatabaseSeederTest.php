<?php

use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:')
        ->and(config('database.connections.sqlite.url'))->toBeEmpty();

    config(['irp_admin.email' => 'admin@ashbhub.com', 'irp_admin.name' => 'ASHBHUB Administrator', 'irp_admin.password' => null]);
});

test('database seeding fails before writing on an unmigrated database', function (): void {
    expect(fn () => $this->seed(DatabaseSeeder::class))
        ->toThrow(RuntimeException::class, 'apply its tenant and scoped RBAC migrations');

    expect(Schema::hasTable('users'))->toBeFalse()
        ->and(Schema::hasTable('permissions'))->toBeFalse()
        ->and(Schema::hasTable('roles'))->toBeFalse();
});

describe('with the canonical scoped authorization schema', function (): void {
    beforeEach(function (): void {
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    });

    test('seeds permission registries and roles repeatedly while preserving existing permissions and grants', function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);

        $expected = PermissionSeeder::definitions()
            + config('notification_permissions') + config('service_time.permissions') + config('cashier.permissions');
        expect(Permission::query()->pluck('slug')->all())->toEqualCanonicalizing(array_keys($expected));

        $existing = Permission::query()->where('slug', 'notifications.view')->sole();
        $existing->forceFill(['description' => 'Local description'])->save();
        $custom = new Permission;
        $custom->forceFill(['slug' => 'custom.review', 'description' => 'Custom permission'])->save();

        $waiter = Role::query()->where('slug', 'waiter')->sole();
        $waiter->permissions()->attach($custom);
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);

        expect($existing->fresh()->description)->toBe('Local description')
            ->and($waiter->fresh()->public_id)->toBe($waiter->public_id)
            ->and(Permission::query()->count())->toBe(count($expected) + 1)
            ->and(Role::query()->count())->toBe(count(RoleSeeder::definitions()))
            ->and($waiter->permissions()->pluck('slug')->all())->toEqualCanonicalizing([
                'custom.review', 'hotels.view', 'outlets.view', 'outlets.areas.view', 'outlets.hours.view', 'tables.view',
            ]);

        foreach (['bartender', 'cashier', 'chef', 'storekeeper', 'internal_auditor'] as $slug) {
            expect(Role::query()->where('slug', $slug)->sole()->permissions()->pluck('slug')->all())
                ->toBe(['hotels.view']);
        }

        expect(Role::query()->where('slug', 'super_admin')->sole()->permissions()->pluck('slug')->all())
            ->toEqualCanonicalizing(array_keys(PermissionSeeder::baselineDefinitions()));
    });

    test('creates a verified platform administrator who can log in and preserves the original password on rerun', function (): void {
        $password = Str::random(24).'Aa1!';
        config(['irp_admin.password' => $password]);
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', config('irp_admin.email'))->sole();
        $hash = $admin->password;
        expect($admin->name)->toBe('ASHBHUB Administrator')
            ->and($admin->isActive())->toBeTrue()
            ->and($admin->email_verified_at)->not->toBeNull()
            ->and(Hash::check($password, $hash))->toBeTrue()
            ->and(app(TenantAccess::class)->platform($admin, 'organizations.create'))->toBeTrue();

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => $password])
            ->assertOk()->assertJsonPath('data.user.email', $admin->email)->json('data.access_token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.email', $admin->email)
            ->assertJsonPath('data.must_change_password', false);

        $this->getJson('/api/v1/organizations')->assertOk();
        $this->getJson('/api/v1/roles')->assertOk();

        config(['irp_admin.password' => null]);
        $this->seed(DatabaseSeeder::class);
        expect(Hash::check($password, $admin->fresh()->password))->toBeTrue()
            ->and(hash_equals($hash, $admin->fresh()->password))->toBeTrue();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_roles', 1);
        expect(DB::table('module_one_audits')->where('action', 'platform.admin.provisioned')->count())->toBe(1);
    });

    test('requires an explicit password in non-interactive mode', function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);

        expect(fn () => $this->artisan('db:seed', ['--class' => UserSeeder::class, '--no-interaction' => true])->run())
            ->toThrow(RuntimeException::class, 'IRP_ADMIN_PASSWORD is required');

        $this->assertDatabaseEmpty('users');
    });

    test('accepts a hidden password prompt for interactive provisioning', function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);
        $password = Str::random(24).'Aa1!';

        $this->artisan('db:seed', ['--class' => UserSeeder::class])
            ->expectsQuestion('Initial platform administrator password', $password)
            ->assertSuccessful();

        expect(Hash::check($password, User::query()->sole()->password))->toBeTrue();
    });

    test('rejects passwords that violate the authentication policy', function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);
        config(['irp_admin.password' => str_repeat('a', 16)]);

        expect(fn () => $this->seed(UserSeeder::class))
            ->toThrow(RuntimeException::class, 'Administrator password must be');

        $this->assertDatabaseEmpty('users');
    });

    test('rejects an existing email regardless of case without promoting or duplicating the account', function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);
        User::factory()->create(['email' => 'Admin@Ashbhub.com', 'status' => 'active']);

        expect(fn () => $this->seed(UserSeeder::class))
            ->toThrow(RuntimeException::class, 'Promotion requires separate explicit authorization');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseEmpty('user_roles');
    });

    test('rolls back administrator creation if the platform grant cannot be persisted', function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);
        config(['irp_admin.password' => Str::random(24).'Aa1!']);
        Event::listen('eloquent.creating: '.UserRole::class, fn (): bool => false);

        expect(fn () => $this->seed(UserSeeder::class))
            ->toThrow(RuntimeException::class, 'Super Admin assignment was rejected');

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('user_roles');
        $this->assertDatabaseEmpty('module_one_audits');
    });

    test('scope restricts a waiter to the assigned hotel and reseeding preserves hotel-specific roles', function (): void {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class]);
        $hotel = Hotel::factory()->create(['status' => 'active'])->refresh();
        $other = Hotel::factory()->create(['status' => 'active'])->refresh();
        $user = User::factory()->create(['status' => 'active']);
        $hotel->organization->members()->forceCreate(['user_id' => $user->id]);
        $hotel->members()->forceCreate(['organization_id' => $hotel->organization_id, 'user_id' => $user->id]);
        $role = Role::query()->whereNull('hotel_id')->where('slug', 'waiter')->sole();
        $role->assignments()->forceCreate([
            'user_id' => $user->id, 'organization_id' => $hotel->organization_id, 'hotel_id' => $hotel->id,
        ]);

        $custom = $hotel->roles()->forceCreate([
            'slug' => 'waiter', 'name' => 'Local waiter', 'description' => 'Tenant-owned role', 'scope' => 'hotel',
        ]);
        $this->seed([RoleSeeder::class, RolePermissionSeeder::class]);

        $access = app(TenantAccess::class);
        expect($access->hotel($user, $hotel, 'hotels.view')->allowed())->toBeTrue()
            ->and($access->hotel($user, $other, 'hotels.view')->denied())->toBeTrue()
            ->and($access->hotel($user, $hotel, 'settings.billing.update')->denied())->toBeTrue()
            ->and($access->platform($user, 'roles.assign'))->toBeFalse()
            ->and($custom->fresh()->permissions()->count())->toBe(0);
    });
});
