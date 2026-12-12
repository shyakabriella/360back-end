<?php

use App\Models\Hotel;
use App\Models\Menu;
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

function menuWorkspaceAdmin(TestCase $test): User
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
        ->where('slug', 'like', 'menus.%')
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

function menuWorkspaceLogin(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): void {
    app('auth')->forgetGuards();

    $test->withToken(
        $user->createToken(
            'menu-workspace-test',
            $abilities
        )->plainTextToken
    );
}

function menuWorkspaceOutlet(
    TestCase $test,
    Hotel $hotel,
    string $code = 'MENU01'
): Outlet {
    $response = $test->postJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets",
        [
            'name' => 'Menu Test Restaurant '.$code,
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

function menuWorkspaceBase(
    Hotel $hotel,
    Outlet $outlet
): string {
    return "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}";
}

it('registers all twenty menu authorization gates', function () {
    $permissions = array_keys(
        config('menu_permissions')
    );

    expect($permissions)->toHaveCount(20);

    foreach ($permissions as $permission) {
        expect(Gate::has($permission))->toBeTrue();
    }
});

it('requires authentication for menu workspace', function () {
    $hotel = Hotel::factory()->create();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/menu-workspace/outlets"
    )->assertUnauthorized();
});

it('lists only outlets belonging to the selected hotel', function () {
    $admin = menuWorkspaceAdmin($this);

    menuWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    $outlet = menuWorkspaceOutlet(
        $this, $hotel, 'MENU01'
    );

    menuWorkspaceOutlet(
        $this, $other, 'MENU02'
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/menu-workspace/outlets"
    )->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath(
            'data.0.public_id',
            $outlet->public_id
        );
});

it('returns menu configuration and permissions', function () {
    $admin = menuWorkspaceAdmin($this);

    menuWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $outlet = menuWorkspaceOutlet($this, $hotel);

    $base = menuWorkspaceBase($hotel, $outlet);

    $response = $this->getJson(
        "{$base}/menu-workspace/options"
    )->assertOk()
        ->assertJsonPath(
            'data.outlet.public_id',
            $outlet->public_id
        )
        ->assertJsonPath(
            'data.configuration.require_preparation_station',
            true
        );

    expect($response->json('data.permissions'))
        ->toHaveCount(20);

    expect($response->json('data.currency'))
        ->not->toBeEmpty();

    expect($response->json('data.content.languages'))
        ->toHaveCount(4);
});

it('returns empty menu statistics for a new outlet', function () {
    $admin = menuWorkspaceAdmin($this);

    menuWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $outlet = menuWorkspaceOutlet($this, $hotel);

    $base = menuWorkspaceBase($hotel, $outlet);

    $this->getJson(
        "{$base}/menu-workspace/statistics"
    )->assertOk()
        ->assertJsonPath('data.total_menus', 0)
        ->assertJsonPath('data.total_categories', 0)
        ->assertJsonPath('data.total_items', 0)
        ->assertJsonPath('data.published_menus', 0);
});

it('returns preparation station directory', function () {
    $admin = menuWorkspaceAdmin($this);

    menuWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $outlet = menuWorkspaceOutlet($this, $hotel);

    $base = menuWorkspaceBase($hotel, $outlet);

    $this->getJson(
        "{$base}/menu-workspace/stations"
    )->assertOk()
        ->assertJsonStructure([
            'data',
            'meta' => [
                'current_page',
                'last_page',
                'total',
            ],
        ]);
});

it('creates a draft menu through the actual staff API', function () {
    $admin = menuWorkspaceAdmin($this);

    menuWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $outlet = menuWorkspaceOutlet($this, $hotel);

    $base = menuWorkspaceBase($hotel, $outlet);

    $response = $this->postJson(
        "{$base}/menus",
        [
            'name' => 'Main Restaurant Menu',
            'code' => 'MENU-TEST01',
            'type' => 'general',
        ]
    )->assertCreated()
        ->assertJsonPath('data.status', 'draft');

    $menuId = $response->json('data.public_id');

    expect(
        Menu::query()
            ->where('public_id', $menuId)
            ->where('hotel_id', $hotel->id)
            ->where('outlet_id', $outlet->id)
            ->exists()
    )->toBeTrue();

    $this->getJson(
        "{$base}/menus"
    )->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson(
        "{$base}/menu-workspace/statistics"
    )->assertOk()
        ->assertJsonPath('data.total_menus', 1)
        ->assertJsonPath('data.draft_menus', 1);
});

it('prevents cross-hotel menu workspace access', function () {
    $admin = menuWorkspaceAdmin($this);

    menuWorkspaceLogin($this, $admin);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    $outlet = menuWorkspaceOutlet($this, $other);

    $base = menuWorkspaceBase($hotel, $outlet);

    foreach (
        ['options', 'statistics', 'stations'] as $action
    ) {
        $this->getJson(
            "{$base}/menu-workspace/{$action}"
        )->assertNotFound();
    }
});

it('denies access without menu permissions', function () {
    menuWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    $user = User::factory()->create();

    menuWorkspaceLogin($this, $user);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/menu-workspace/outlets"
    );

    expect($response->status())->toBeIn([403, 404]);
});

it('rejects password-change restricted tokens', function () {
    $admin = menuWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    menuWorkspaceLogin(
        $this,
        $admin,
        ['password:change']
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/menu-workspace/outlets"
    )->assertForbidden();
});
