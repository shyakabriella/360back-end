<?php

use App\Models\Hotel;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:')
        ->and(config('database.connections.sqlite.url'))->toBeEmpty();
});

function moduleOneAdmin(TestCase $test): User
{
    config(['irp_admin.name' => null, 'irp_admin.email' => null, 'irp_admin.password' => Str::random(24).'Aa1!']);
    $test->seed(DatabaseSeeder::class);

    return User::query()->where('email', 'admin@ashbhub.com')->firstOrFail();
}

function moduleOneActAs(TestCase $test, User $user): TestCase
{
    app('auth')->forgetGuards();

    return $test->withToken($user->createToken('module-tests', ['*'])->plainTextToken);
}

function moduleOneRole(string $slug): Role
{
    return Role::query()->whereNull('hotel_id')->where('slug', $slug)->firstOrFail();
}

function moduleOneMember(User $user, Organization $organization, ?string $role = null, ?Hotel $hotel = null): void
{
    $organization->members()->forceCreate(['user_id' => $user->id]);
    if ($hotel !== null) {
        $hotel->members()->forceCreate(['organization_id' => $organization->id, 'user_id' => $user->id]);
    }
    if ($role !== null) {
        moduleOneRole($role)->assignments()->forceCreate([
            'user_id' => $user->id, 'organization_id' => $organization->id, 'hotel_id' => $hotel?->id,
        ]);
    }
}

it('returns JSON 401 without an identity', function (): void {
    $this->get('/api/v1/hotels')->assertUnauthorized();
    $this->postJson('/api/v1/organizations', ['name' => 'Untrusted'])->assertUnauthorized();
});

it('registers, searches, edits and suspends organizations and manages multiple properties', function (): void {
    $admin = moduleOneAdmin($this);
    moduleOneActAs($this, $admin);
    $base = '/api/v1';
    $org = $this->postJson("{$base}/organizations", ['name' => 'Kigali Group', 'type' => 'group', 'country' => 'rw'])
        ->assertCreated()->assertJsonPath('data.country', 'RW')->json('data.id');
    $this->patchJson("{$base}/organizations/{$org}", ['registration_number' => 'REG-1'])
        ->assertOk()->assertJsonPath('data.registration_number', 'REG-1');
    $this->getJson("{$base}/organizations?search=Kigali&per_page=1")->assertOk()->assertJsonPath('meta.total', 1);

    $hotel = $this->postJson("{$base}/hotels", [
        'organization' => $org, 'name' => 'Kigali Resort', 'code' => 'kr-1', 'business_type' => 'resort',
    ])->assertCreated()->assertJsonPath('data.code', 'KR-1')->assertJsonPath('data.organization', $org)->json('data.id');
    $secondHotel = $this->postJson("{$base}/hotels", [
        'organization' => $org, 'name' => 'Kigali Bar', 'code' => 'KB-1', 'business_type' => 'bar',
    ])->assertCreated()->json('data.id');
    expect(Str::isUlid($org) && Str::isUlid($hotel) && Str::isUlid($secondHotel))->toBeTrue()
        ->and($secondHotel)->not->toBe($hotel);
    $this->getJson("{$base}/hotels?organization={$org}&business_type=resort")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("{$base}/hotels/{$hotel}/settings")->assertOk()->assertJsonPath('data.currency', 'RWF')
        ->assertJsonPath('data.timezone', 'Africa/Kigali')->assertJsonPath('data.language', 'en');
    $this->patchJson("{$base}/hotels/{$hotel}/settings", ['tax_rate' => 18, 'operations' => ['accepts_orders' => true]])
        ->assertOk()->assertJsonPath('data.tax_rate', '18.00');
    $this->patchJson("{$base}/hotels/{$hotel}/settings", ['operations' => ['prices_include_tax' => true]])
        ->assertOk()->assertJsonPath('data.operations.accepts_orders', true);
    $this->patchJson("{$base}/hotels/{$hotel}", ['sector' => 'Kacyiru'])->assertOk()->assertJsonPath('data.sector', 'Kacyiru');
    $this->patchJson("{$base}/organizations/{$org}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
    $this->getJson("{$base}/hotels/{$hotel}/settings")->assertForbidden();
    $this->patchJson("{$base}/organizations/{$org}/activate")->assertOk();
    $this->patchJson("{$base}/hotels/{$hotel}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
    $this->patchJson("{$base}/hotels/{$hotel}/activate")->assertOk()->assertJsonPath('data.status', 'active');
    $this->deleteJson("{$base}/hotels/{$hotel}")->assertNoContent();
    $this->getJson("{$base}/hotels/{$hotel}")->assertNotFound();
    $this->patchJson("{$base}/hotels/{$hotel}/restore")->assertOk();
    $this->getJson("{$base}/hotels/{$hotel}/settings")->assertOk()->assertJsonPath('data.tax_rate', '18.00');
    foreach (['organization.created', 'organization.update', 'organization.suspend', 'organization.activate'] as $action) {
        $this->assertDatabaseHas('module_one_audits', ['actor_id' => $admin->id, 'subject' => $org, 'action' => $action]);
    }
    foreach (['hotel.created', 'hotel.update', 'hotel.suspend', 'hotel.activate', 'hotel.settings.updated', 'hotel.delete', 'hotel.restore'] as $action) {
        $this->assertDatabaseHas('module_one_audits', ['actor_id' => $admin->id, 'subject' => $hotel, 'action' => $action]);
    }
});

it('validates client identifiers, types and settings and reserves independent property slots', function (): void {
    moduleOneActAs($this, moduleOneAdmin($this));
    $organization = Organization::factory()->create(['type' => 'independent']);
    $this->postJson('/api/v1/organizations', ['status' => 'suspended'])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'type', 'status']);
    $input = ['organization' => $organization->public_id, 'name' => 'First Property', 'code' => 'ONE', 'business_type' => 'hotel'];
    $hotel = $this->postJson('/api/v1/hotels', $input)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/hotels', [...$input, 'business_type' => 'casino'])->assertUnprocessable()->assertJsonValidationErrors('business_type');
    $this->postJson('/api/v1/hotels', [...$input, 'code' => 'TWO'])->assertUnprocessable()->assertJsonValidationErrors('organization');
    $this->patchJson("/api/v1/hotels/{$hotel}", ['organization_id' => 42])->assertUnprocessable()->assertJsonValidationErrors('organization_id');
    $this->patchJson("/api/v1/hotels/{$hotel}/settings", ['tax_rate' => 101, 'operations' => ['admin' => true]])
        ->assertUnprocessable()->assertJsonValidationErrors(['tax_rate', 'operations']);
});

it('isolates employees from other properties and organizations and revokes access on suspension', function (): void {
    $admin = moduleOneAdmin($this);
    $mine = Hotel::factory()->create();
    $sibling = Hotel::factory()->for($mine->organization)->create();
    $foreign = Hotel::factory()->create();
    $employee = User::factory()->create();
    moduleOneMember($employee, $mine->organization, 'employee', $mine);
    moduleOneActAs($this, $employee);
    $this->getJson('/api/v1/hotels')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->public_id);
    $this->getJson("/api/v1/hotels/{$sibling->public_id}")->assertNotFound();
    $this->patchJson("/api/v1/hotels/{$foreign->public_id}", [])->assertNotFound();
    $this->getJson("/api/v1/organizations/{$foreign->organization->public_id}")->assertNotFound();
    $this->getJson("/api/v1/hotels/{$mine->public_id}/settings")->assertForbidden();
    $this->getJson('/api/v1/roles')->assertForbidden();

    moduleOneActAs($this, $admin)->patchJson("/api/v1/hotels/{$mine->public_id}/suspend")->assertOk();
    moduleOneActAs($this, $employee)->getJson("/api/v1/hotels/{$mine->public_id}")->assertNotFound();
    $this->getJson('/api/v1/hotels')->assertJsonCount(0, 'data');
});

it('grants and revokes memberships under their tenant and refuses unsafe role assignments', function (): void {
    $admin = moduleOneAdmin($this);
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->for($hotel->organization)->create();
    $foreign = Hotel::factory()->create();
    $owner = User::factory()->create();
    $employee = User::factory()->create();
    moduleOneMember($owner, $hotel->organization, 'hotel_owner');
    moduleOneActAs($this, $owner);
    $org = "/api/v1/organizations/{$hotel->organization->public_id}";
    $property = "/api/v1/hotels/{$hotel->public_id}";
    $this->getJson('/api/v1/organizations')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/roles?organization={$hotel->organization->public_id}")->assertOk()->assertJsonPath('data.0.slug', 'hotel_owner');
    $this->getJson("/api/v1/hotels/{$foreign->public_id}")->assertNotFound();

    $enrollment = ['email' => $employee->email, 'roles' => []];
    $this->postJson("{$org}/members", $enrollment)->assertForbidden();
    $orgMember = moduleOneActAs($this, $admin)->postJson("{$org}/members", $enrollment)
        ->assertCreated()->assertJsonPath('data.roles', [])->json('data.id');
    moduleOneActAs($this, $owner);
    $this->getJson("{$org}/members?search=".urlencode($employee->name))->assertOk()->assertJsonCount(1, 'data');
    $payload = ['organization_member' => $orgMember, 'roles' => [moduleOneRole('super_admin')->public_id]];
    $this->postJson("{$property}/members", $payload)->assertForbidden();
    $payload['roles'] = [moduleOneRole('employee')->public_id];
    $member = $this->postJson("{$property}/members", $payload)->assertCreated()->json('data.id');
    $this->postJson("{$property}/members", $payload)->assertConflict();
    $this->patchJson("/api/v1/hotels/{$other->public_id}/members/{$member}", ['roles' => $payload['roles']])->assertNotFound();
    $this->patchJson("{$property}/members/{$member}", ['roles' => [moduleOneRole('waiter')->public_id]])->assertOk()
        ->assertJsonPath('data.roles.0', moduleOneRole('waiter')->public_id);
    $this->getJson("{$property}/members")->assertOk()->assertJsonMissingPath('data.0.email');
    $this->deleteJson("{$property}/members/{$member}")->assertNoContent();
    $this->postJson("{$property}/members", $payload)->assertCreated()->assertJsonPath('data.id', $member);

    $this->deleteJson("{$org}/members/{$orgMember}")->assertNoContent();
    $this->assertDatabaseMissing('user_roles', ['user_id' => $employee->id, 'hotel_id' => $hotel->id]);
    $this->assertDatabaseHas('module_one_audits', ['actor_id' => $admin->id, 'subject' => $hotel->organization->public_id, 'action' => 'organizations.members.assign']);
    $this->assertDatabaseHas('module_one_audits', ['actor_id' => $owner->id, 'subject' => $hotel->public_id, 'action' => 'hotels.members.remove']);
    $grantAudits = DB::table('module_one_audits')->where('actor_id', $owner->id)
        ->where('subject', $hotel->public_id)->where('action', 'hotels.members.assign')->pluck('details');
    expect($grantAudits->map(fn (string $details) => json_decode($details, true)['roles'])->all())
        ->toContain([moduleOneRole('waiter')->public_id]);
    moduleOneActAs($this, $employee)->getJson($property)->assertNotFound();
});

it('creates property-specific roles and denies permission escalation and cross-hotel assignment', function (): void {
    moduleOneAdmin($this);
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->for($hotel->organization)->create();
    $owner = User::factory()->create();
    $employee = User::factory()->create();
    moduleOneMember($owner, $hotel->organization, 'hotel_owner');
    moduleOneMember($employee, $hotel->organization);
    $member = $hotel->organization->members()->where('user_id', $employee->id)->firstOrFail();
    moduleOneActAs($this, $owner);
    $root = "/api/v1/hotels/{$hotel->public_id}";
    $attributes = ['name' => 'Shift Coordinator', 'slug' => 'shift_coordinator', 'description' => 'Coordinates daily shifts.'];
    $this->postJson("{$root}/roles", [...$attributes, 'permissions' => ['organizations.suspend']])->assertForbidden();
    $role = $this->postJson("{$root}/roles", [...$attributes, 'permissions' => ['hotels.view']])
        ->assertCreated()->assertJsonPath('data.permissions.0', 'hotels.view')->json('data.id');

    $this->getJson("/api/v1/roles/{$role}?hotel={$other->public_id}")->assertNotFound();
    $this->getJson("/api/v1/roles/{$role}?hotel={$hotel->public_id}")->assertOk();
    $this->getJson("/api/v1/permissions?hotel={$hotel->public_id}&search=hotels.settings")->assertOk()->assertJsonCount(2, 'data');
    $payload = ['organization_member' => $member->public_id, 'roles' => [$role]];
    $this->postJson("/api/v1/hotels/{$other->public_id}/members", $payload)->assertForbidden();
    $this->postJson("{$root}/members", $payload)->assertCreated();
    moduleOneActAs($this, $employee)->getJson($root)->assertOk();
    moduleOneActAs($this, $owner)->patchJson("{$root}/roles/{$role}", ['status' => 'inactive'])->assertOk();
    moduleOneActAs($this, $employee)->getJson($root)->assertNotFound();
});

it('seeds the platform idempotently, preserves passwords and refuses existing account takeover', function (): void {
    $admin = moduleOneAdmin($this);
    $expected = [
        'super_admin', 'platform_support', 'hotel_owner', 'general_manager', 'operations_manager',
        'department_manager', 'food_beverage_manager', 'restaurant_manager', 'restaurant_supervisor',
        'waiter', 'head_chef', 'chef', 'kitchen_assistant', 'bar_manager', 'bartender', 'cashier',
        'procurement_manager', 'procurement_officer', 'inventory_manager', 'storekeeper', 'finance_manager',
        'accountant', 'internal_auditor', 'hr_manager', 'hr_officer', 'payroll_officer', 'employee',
    ];
    expect(Role::query()->pluck('slug')->all())->toEqualCanonicalizing($expected);
    $expectedPermissions = PermissionSeeder::definitions()
        + config('notification_permissions') + config('service_time.permissions') + config('cashier.permissions');
    $apartmentActions = [
        'categories' => ['view', 'create', 'update', 'delete', 'restore', 'publish', 'images', 'reorder'],
        'units' => ['view', 'create', 'update', 'delete', 'restore', 'activate', 'deactivate', 'maintenance', 'history', 'reorder'],
        'availability' => ['view', 'create', 'update', 'cancel', 'history'],
        'reservations' => ['view', 'create', 'update', 'confirm', 'cancel', 'no_show', 'override', 'history'],
        'maintenance' => ['view', 'create', 'update', 'status', 'history', 'attach'],
        'amenities' => ['view', 'create', 'update', 'activate', 'deactivate', 'assign', 'categories', 'history'],
        'pricing' => ['view', 'create', 'update', 'activate', 'deactivate', 'calculate', 'history'],
    ];
    foreach (['view', 'check_in', 'check_out', 'identity', 'early', 'late', 'transfer', 'extend', 'guests', 'charge', 'clean', 'history', 'exception'] as $action) {
        $expectedPermissions["front-desk.{$action}"] = true;
    }
    foreach ($apartmentActions as $module => $actions) {
        foreach ($actions as $action) {
            $expectedPermissions["apartment-{$module}.{$action}"] = true;
        }
    }
    expect(Permission::query()->pluck('slug')->all())->toEqualCanonicalizing(array_keys($expectedPermissions));
    expect(moduleOneRole('platform_support')->permissions()->pluck('slug')->all())
        ->toEqualCanonicalizing(['organizations.view', 'hotels.view']);
    expect(moduleOneRole('employee')->permissions()->pluck('slug')->all())->toBe(['hotels.view']);
    expect(Hash::check(config('irp_admin.password'), $admin->password))->toBeTrue();
    $hash = $admin->password;
    config(['irp_admin.password' => Str::random(24).'Aa1!']);
    $this->seed(DatabaseSeeder::class);
    expect($admin->refresh()->password)->toBe($hash);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('user_roles', 1);
    $this->assertDatabaseCount('roles', 27);
    $other = User::factory()->create();
    config(['irp_admin.email' => strtoupper($other->email)]);
    expect(fn () => $this->seed(UserSeeder::class))->toThrow(RuntimeException::class, 'belongs to an existing account');
    $this->assertDatabaseCount('user_roles', 1);
});

it('rejects production provisioning without secure explicit configuration', function (): void {
    moduleOneAdmin($this);
    $this->app->instance('env', 'production');
    config(['irp_admin.name' => null, 'irp_admin.email' => null, 'irp_admin.password' => null]);
    expect(fn () => $this->seed(UserSeeder::class))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('users', 1);
});

it('enforces grant scope, unique nullable scopes and tenant membership foreign keys', function (): void {
    $admin = moduleOneAdmin($this);
    $hotel = Hotel::factory()->create();
    $foreign = Hotel::factory()->create();
    $user = User::factory()->create();
    moduleOneMember($user, $hotel->organization, 'employee', $hotel);

    $invalid = [
        ['role_id' => moduleOneRole('super_admin')->id, 'user_id' => $admin->id],
        ['role_id' => moduleOneRole('employee')->id, 'user_id' => $user->id],
        ['role_id' => moduleOneRole('employee')->id, 'user_id' => $user->id, 'organization_id' => $hotel->organization_id, 'hotel_id' => $hotel->id],
        ['role_id' => moduleOneRole('employee')->id, 'user_id' => $user->id, 'organization_id' => $hotel->organization_id, 'hotel_id' => $foreign->id],
        ['role_id' => moduleOneRole('super_admin')->id, 'user_id' => $user->id, 'organization_id' => $hotel->organization_id, 'hotel_id' => $hotel->id],
    ];
    foreach ($invalid as $grant) {
        expect(fn () => UserRole::query()->forceCreate($grant))->toThrow(QueryException::class);
    }
    expect(fn () => DB::table('hotel_memberships')->insert([
        'public_id' => (string) str()->ulid(), 'organization_id' => $hotel->organization_id,
        'hotel_id' => $foreign->id, 'user_id' => $user->id,
    ]))->toThrow(QueryException::class);
});

it('checks token abilities before applying tenant permissions', function (): void {
    $admin = moduleOneAdmin($this);
    $tokenUser = $admin;
    $missing = $tokenUser->createToken('restricted', ['another-module'])->plainTextToken;
    $authorized = $tokenUser->createToken('module-01', ['module01'])->plainTextToken;

    $this->getJson('/api/v1/roles', ['Authorization' => "Bearer {$missing}"])->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/roles', ['Authorization' => "Bearer {$authorized}"])->assertOk();
});

it('limits platform support to profiles and lets organization owners recover only their properties', function (): void {
    $admin = moduleOneAdmin($this);
    $hotel = Hotel::factory()->create();
    $foreign = Hotel::factory()->create();
    $owner = User::factory()->create();
    moduleOneMember($owner, $hotel->organization, 'hotel_owner');
    $support = User::factory()->create();
    moduleOneRole('platform_support')->assignments()->forceCreate(['user_id' => $support->id]);

    $root = "/api/v1/hotels/{$hotel->public_id}";
    moduleOneActAs($this, $support)->getJson($root)->assertOk();
    $this->assertDatabaseHas('module_one_audits', ['actor_id' => $support->id, 'action' => 'platform.read', 'subject' => $hotel->public_id]);
    $this->getJson("{$root}/settings")->assertForbidden();
    $this->getJson("{$root}/members")->assertForbidden();
    $this->patchJson("{$root}/suspend")->assertForbidden();
    $this->postJson('/api/v1/organizations', ['name' => 'Denied', 'type' => 'group'])->assertForbidden();

    moduleOneActAs($this, $owner)->patchJson("{$root}/suspend")->assertOk();
    $this->getJson("{$root}/settings")->assertForbidden();
    $this->patchJson("{$root}/activate")->assertOk();
    $this->patchJson("/api/v1/hotels/{$foreign->public_id}/activate")->assertNotFound();
    $org = "/api/v1/organizations/{$hotel->organization->public_id}";
    $this->patchJson("{$org}/suspend")->assertForbidden();

    moduleOneActAs($this, $admin)->patchJson("{$org}/suspend")->assertOk();
    moduleOneActAs($this, $owner)->getJson($root)->assertNotFound();
    $this->getJson('/api/v1/hotels')->assertJsonCount(0, 'data');
});

it('returns module navigation capabilities on login and me even before the first organization or hotel exists', function (): void {
    $admin = moduleOneAdmin($this);
    $this->assertDatabaseEmpty('organizations');
    $this->assertDatabaseEmpty('hotels');
    $expected = [
        'view_organizations' => true,
        'create_organizations' => true,
        'view_hotels' => true,
        'create_hotels' => true,
        'view_departments' => true,
        'view_outlets' => true,
        'view_tables' => true,
        'view_qr_codes' => false,
        'view_customer_sessions' => false,
        'view_menu' => false,
        'view_service_requests' => false,
        'view_platform_roles' => true,
        'view_platform_permissions' => true,
    ];

    $login = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => config('irp_admin.password')])
        ->assertOk()->assertJsonPath('data.user.capabilities.module01', $expected);

    $this->withToken($login->json('data.access_token'))->getJson('/api/v1/auth/me')->assertOk()
        ->assertJsonPath('data.capabilities.module01', $expected)
        ->assertJsonMissingPath('data.access_token')
        ->assertJsonMissingPath('data.password');

    $this->getJson('/api/v1/hotels?per_page=1')->assertOk()->assertJsonPath('meta.total', 0);
});

it('derives navigation from active scoped grants and excludes password-change tokens', function (): void {
    $admin = moduleOneAdmin($this);
    $owner = User::factory()->create();
    $waiter = User::factory()->create();
    $organization = Organization::factory()->create();
    moduleOneMember($owner, $organization, 'hotel_owner');

    moduleOneActAs($this, $owner)->getJson('/api/v1/auth/me')->assertOk()
        ->assertJsonPath('data.capabilities.module01.view_organizations', true)
        ->assertJsonPath('data.capabilities.module01.create_organizations', false)
        ->assertJsonPath('data.capabilities.module01.view_hotels', false)
        ->assertJsonPath('data.capabilities.module01.create_hotels', true)
        ->assertJsonPath('data.capabilities.module01.view_platform_roles', false);

    $hotel = Hotel::factory()->create(['organization_id' => $organization->id]);
    Hotel::factory()->create();
    moduleOneMember($waiter, $organization, 'waiter', $hotel);
    moduleOneActAs($this, $waiter)->getJson('/api/v1/auth/me')->assertOk()
        ->assertJsonPath('data.capabilities.module01.view_organizations', false)
        ->assertJsonPath('data.capabilities.module01.view_hotels', true)
        ->assertJsonPath('data.capabilities.module01.create_hotels', false);
    $this->getJson('/api/v1/auth/hotels')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $hotel->public_id);
    $hotel->members()->where('user_id', $waiter->id)->update(['status' => 'inactive']);
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.capabilities.module01.view_hotels', false);
    $this->getJson('/api/v1/auth/hotels')->assertOk()->assertJsonCount(0, 'data');

    app('auth')->forgetGuards();
    $token = $admin->createToken('limited', ['password:change'])->plainTextToken;
    $capabilities = $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->json('data.capabilities.module01');
    expect(array_unique(array_values($capabilities), SORT_REGULAR))->toBe([false]);
    $this->getJson('/api/v1/hotels')->assertForbidden();
});

it('does not enroll a suspended account and permits removing its existing memberships', function (): void {
    $admin = moduleOneAdmin($this);
    $organization = Organization::factory()->create();
    $suspended = User::factory()->create(['status' => 'suspended']);
    $root = "/api/v1/organizations/{$organization->public_id}/members";

    moduleOneActAs($this, $admin)->postJson($root, ['email' => $suspended->email, 'roles' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $member = $organization->members()->forceCreate(['user_id' => $suspended->id]);
    $this->patchJson("{$root}/{$member->public_id}", ['roles' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('member');
    $this->deleteJson("{$root}/{$member->public_id}")->assertNoContent();
    expect($member->refresh()->status)->toBe('inactive');
});

it('paginates filtered hotel records using public identifiers and approved query fields', function (): void {
    $admin = moduleOneAdmin($this);
    $organization = Organization::factory()->create();
    $first = Hotel::factory()->create(['organization_id' => $organization->id, 'status' => 'suspended']);
    $second = Hotel::factory()->create(['organization_id' => $organization->id, 'status' => 'suspended']);
    Hotel::factory()->create(['organization_id' => $organization->id]);
    Hotel::factory()->create(['status' => 'suspended']);

    $response = moduleOneActAs($this, $admin)->getJson("/api/v1/hotels?organization={$organization->public_id}&status=suspended&per_page=1&unused=ignored")
        ->assertOk()->assertJsonPath('data.0.id', $first->public_id)
        ->assertJsonPath('data.0.organization', $organization->public_id)
        ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2)
        ->assertJsonMissingPath('data.0.organization_id');

    $next = $response->json('links.next');
    expect($next)->toContain('status=suspended')->not->toContain('unused');
    $this->getJson($next)->assertOk()->assertJsonPath('data.0.id', $second->public_id);
});
