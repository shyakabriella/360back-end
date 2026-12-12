<?php

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');

    expect(
        config('database.connections.sqlite.database')
    )->toBe(':memory:');

    expect(
        config('database.connections.sqlite.url')
    )->toBeEmpty();
});

function sessionWorkspaceAdmin(TestCase $test): User
{
    config([
        'irp_admin.name' => null,
        'irp_admin.email' => null,
        'irp_admin.password' => Str::random(24).'Aa1!',
    ]);

    $test->seed(DatabaseSeeder::class);

    $role = Role::query()
        ->where('slug', 'super_admin')
        ->firstOrFail();

    $permissions = Permission::query()
        ->where('slug', 'like', 'customer-sessions.%')
        ->pluck('id');

    foreach ($permissions as $permission) {
        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'permission_id' => $permission,
        ]);
    }

    return User::query()
        ->where('email', 'admin@ashbhub.com')
        ->firstOrFail();
}

function sessionWorkspaceLogin(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): void {
    app('auth')->forgetGuards();

    $test->withToken(
        $user->createToken(
            'session-workspace-test',
            $abilities
        )->plainTextToken
    );
}

function sessionWorkspaceOutlet(
    TestCase $test,
    Hotel $hotel,
    string $code = 'SES01'
): Outlet {
    $response = $test->postJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets",
        [
            'name' => 'Session Test Restaurant '.$code,
            'code' => $code,
            'type' => 'restaurant',
            'seating_capacity' => 100,
            'dine_in_enabled' => true,
            'qr_ordering_enabled' => true,
        ]
    )->assertCreated();

    return Outlet::query()
        ->where(
            'public_id',
            $response->json('data.public_id')
        )
        ->firstOrFail();
}

it('registers all twelve session authorization gates', function () {
    $permissions = array_keys(
        config('customer_session_permissions')
    );

    expect($permissions)->toHaveCount(12);

    foreach ($permissions as $permission) {
        expect(Gate::has($permission))->toBeTrue();
    }
});

it('requires staff authentication', function () {
    $hotel = Hotel::factory()->create();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/session-workspace/outlets"
    )->assertUnauthorized();
});

it('returns authorized hotel outlets', function () {
    $admin = sessionWorkspaceAdmin($this);

    sessionWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    $outlet = sessionWorkspaceOutlet(
        $this, $hotel, 'SES01'
    );

    sessionWorkspaceOutlet(
        $this, $other, 'SES02'
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/session-workspace/outlets"
    )->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath(
            'data.0.public_id',
            $outlet->public_id
        );
});

it('returns session configuration and permissions', function () {
    $admin = sessionWorkspaceAdmin($this);

    sessionWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();

    $outlet = sessionWorkspaceOutlet($this, $hotel);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/session-workspace/options"
    )->assertOk()
        ->assertJsonPath(
            'data.configuration.require_staff_approval',
            true
        )
        ->assertJsonPath(
            'data.configuration.allow_automatic_join',
            false
        );

    expect($response->json('data.permissions'))
        ->toHaveCount(12);
});

it('returns zero statistics for a new outlet', function () {
    $admin = sessionWorkspaceAdmin($this);

    sessionWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();

    $outlet = sessionWorkspaceOutlet($this, $hotel);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/session-workspace/statistics"
    )->assertOk()
        ->assertJsonPath('data.total_sessions', 0)
        ->assertJsonPath('data.active_sessions', 0)
        ->assertJsonPath('data.pending_sessions', 0)
        ->assertJsonPath('data.occupied_tables', 0);
});

it('loads the existing staff customer session directory', function () {
    $admin = sessionWorkspaceAdmin($this);

    sessionWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();

    $outlet = sessionWorkspaceOutlet($this, $hotel);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/customer-sessions"
    )->assertOk()
        ->assertJsonCount(0, 'data');
});

it('prevents cross-hotel session workspace access', function () {
    $admin = sessionWorkspaceAdmin($this);

    sessionWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    $outlet = sessionWorkspaceOutlet($this, $other);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/session-workspace/options"
    )->assertNotFound();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/session-workspace/statistics"
    )->assertNotFound();
});

it('denies users without session permissions', function () {
    sessionWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    $user = User::factory()->create();

    sessionWorkspaceLogin($this, $user);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/session-workspace/outlets"
    );

    expect($response->status())->toBeIn([403, 404]);
});

it('rejects password-change restricted tokens', function () {
    $admin = sessionWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    sessionWorkspaceLogin(
        $this,
        $admin,
        ['password:change']
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/session-workspace/outlets"
    )->assertForbidden();
});
