<?php

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');
    expect(config('database.connections.sqlite.url'))->toBeEmpty();
});

function tableWorkspaceAdmin(TestCase $test): User
{
    config([
        'irp_admin.name' => null,
        'irp_admin.email' => null,
        'irp_admin.password' => Str::random(24).'Aa1!',
    ]);

    $test->seed(DatabaseSeeder::class);

    return User::query()
        ->where('email', 'admin@ashbhub.com')
        ->firstOrFail();
}

function tableWorkspaceLogin(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): void {
    app('auth')->forgetGuards();

    $test->withToken(
        $user->createToken(
            'table-workspace-test',
            $abilities
        )->plainTextToken
    );
}

function tableWorkspaceOutlet(
    TestCase $test,
    Hotel $hotel,
    string $code = 'TABLE01'
): Outlet {
    $response = $test->postJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets",
        [
            'name' => 'Table Test Restaurant '.$code,
            'code' => $code,
            'type' => 'restaurant',
            'seating_capacity' => 100,
            'dine_in_enabled' => true,
        ]
    )->assertCreated();

    return Outlet::query()
        ->where(
            'public_id',
            $response->json('data.public_id')
        )
        ->firstOrFail();
}

it('requires authentication to list table workspace outlets', function () {
    $hotel = Hotel::factory()->create();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/table-workspace/outlets"
    )->assertUnauthorized();
});

it('returns authorized outlets for the selected property', function () {
    $admin = tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    tableWorkspaceLogin($this, $admin);

    $outlet = tableWorkspaceOutlet(
        $this,
        $hotel,
        'RES01'
    );

    tableWorkspaceOutlet(
        $this,
        $other,
        'RES02'
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/table-workspace/outlets"
    )->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.public_id', $outlet->public_id)
        ->assertJsonPath('meta.total', 1);
});

it('returns the existing table configuration registry', function () {
    $admin = tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    tableWorkspaceLogin($this, $admin);

    $outlet = tableWorkspaceOutlet($this, $hotel);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/table-workspace/options"
    )->assertOk()
        ->assertJsonPath('data.hotel.public_id', $hotel->public_id)
        ->assertJsonPath('data.outlet.public_id', $outlet->public_id);

    expect($response->json('data.permissions')['tables.view'])
        ->toBeTrue();

    expect($response->json('data.configuration'))
        ->not->toBeEmpty();
});

it('returns service areas belonging to the selected outlet', function () {
    $admin = tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    tableWorkspaceLogin($this, $admin);

    $outlet = tableWorkspaceOutlet($this, $hotel);

    $other = tableWorkspaceOutlet(
        $this,
        $hotel,
        'TABLE02'
    );

    $this->postJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/areas",
        [
            'name' => 'Indoor Dining',
            'code' => 'INDOOR',
            'type' => 'indoor',
            'capacity' => 60,
        ]
    )->assertCreated();

    $this->postJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$other->public_id}/areas",
        [
            'name' => 'Private Area',
            'code' => 'PRIVATE',
            'type' => 'private',
        ]
    )->assertCreated();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/table-workspace/options"
    )->assertOk()
        ->assertJsonCount(1, 'data.areas.data')
        ->assertJsonPath('data.areas.data.0.code', 'INDOOR');
});

it('prevents cross-hotel table workspace access', function () {
    $admin = tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    tableWorkspaceLogin($this, $admin);

    $outlet = tableWorkspaceOutlet($this, $other);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/table-workspace/options"
    )->assertNotFound();
});

it('prevents access to another hotel statistics', function () {
    $admin = tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    tableWorkspaceLogin($this, $admin);

    $outlet = tableWorkspaceOutlet($this, $other);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/table-workspace/statistics"
    )->assertNotFound();
});

it('denies users without table permissions', function () {
    tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    $user = User::factory()->create();

    tableWorkspaceLogin($this, $user);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/table-workspace/outlets"
    );

    expect($response->status())->toBeIn([403, 404]);
});

it('returns zero statistics for an empty outlet', function () {
    $admin = tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    tableWorkspaceLogin($this, $admin);

    $outlet = tableWorkspaceOutlet($this, $hotel);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/table-workspace/statistics"
    )->assertOk()
        ->assertJsonPath('data.total', 0);
});

it('rejects password-change restricted tokens', function () {
    $admin = tableWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    tableWorkspaceLogin(
        $this,
        $admin,
        ['password:change']
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/table-workspace/outlets"
    )->assertForbidden();
});
