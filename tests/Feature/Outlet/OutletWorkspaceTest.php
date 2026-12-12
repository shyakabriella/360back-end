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

function outletWorkspaceAdmin(TestCase $test): User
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

function outletWorkspaceLogin(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): void {
    app('auth')->forgetGuards();

    $test->withToken(
        $user->createToken(
            'outlet-workspace-test',
            $abilities
        )->plainTextToken
    );
}

function outletWorkspaceCreate(
    TestCase $test,
    Hotel $hotel,
    string $code = 'RES01'
): Outlet {
    $response = $test->postJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets",
        [
            'name' => 'Restaurant '.$code,
            'code' => $code,
            'type' => 'restaurant',
            'seating_capacity' => 50,
            'dine_in_enabled' => true,
        ]
    )->assertCreated();

    return Outlet::query()
        ->where('public_id', $response->json('data.public_id'))
        ->firstOrFail();
}

it('rejects unauthenticated outlet workspace access', function () {
    $hotel = Hotel::factory()->create();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/options"
    )->assertUnauthorized();
});

it('returns authorized outlet configuration options', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    outletWorkspaceLogin($this, $admin);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/options"
    )->assertOk()
        ->assertJsonCount(10, 'data.types')
        ->assertJsonCount(10, 'data.area_types')
        ->assertJsonCount(7, 'data.station_types')
        ->assertJsonCount(7, 'data.assignment_types');

    expect($response->json('data.permissions')['outlets.create'])
        ->toBeTrue();
});

it('creates and updates a hotel outlet', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    outletWorkspaceLogin($this, $admin);

    $outlet = outletWorkspaceCreate($this, $hotel);

    $base = "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}";

    $this->patchJson($base, [
        'name' => 'Updated Restaurant',
        'seating_capacity' => 80,
    ])->assertOk()
        ->assertJsonPath('data.name', 'Updated Restaurant')
        ->assertJsonPath('data.seating_capacity', 80);

    $this->postJson($base.'/open')
        ->assertOk()
        ->assertJsonPath('data.operational_status', 'open');

    $this->postJson($base.'/close', ['temporary' => true])
        ->assertOk()
        ->assertJsonPath('data.operational_status', 'temporarily_closed');
});

it('prevents cross-hotel outlet access', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    outletWorkspaceLogin($this, $admin);

    $outlet = outletWorkspaceCreate($this, $other);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}"
    )->assertNotFound();
});

it('denies an account without outlet permissions', function () {
    outletWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $user = User::factory()->create();

    outletWorkspaceLogin($this, $user);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/options"
    );

    expect($response->status())->toBeIn([403, 404]);
});

it('requires deactivation before outlet archival', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    outletWorkspaceLogin($this, $admin);

    $outlet = outletWorkspaceCreate($this, $hotel);

    $base = "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}";

    $this->deleteJson($base)->assertUnprocessable();

    $this->patchJson($base.'/deactivate')->assertOk();

    $this->deleteJson($base)->assertNoContent();

    expect($outlet->fresh()->trashed())->toBeTrue();
});

it('creates service areas and protects their parent outlet', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    outletWorkspaceLogin($this, $admin);

    $outlet = outletWorkspaceCreate($this, $hotel);

    $base = "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}";

    $this->postJson($base.'/areas', [
        'name' => 'Indoor Dining',
        'code' => 'INDOOR',
        'type' => 'indoor',
        'capacity' => 40,
    ])->assertCreated();

    $this->getJson($base.'/areas')
        ->assertOk()
        ->assertJsonCount(1, 'data.data');

    $this->patchJson($base.'/deactivate')->assertOk();

    $this->deleteJson($base)->assertUnprocessable();
});

it('saves a complete weekly schedule', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    outletWorkspaceLogin($this, $admin);

    $outlet = outletWorkspaceCreate($this, $hotel);

    $schedule = [];

    foreach (range(1, 7) as $day) {
        $schedule[] = [
            'day_of_week' => $day,
            'is_closed' => false,
            'is_open_24_hours' => false,
            'opens_at' => '07:00',
            'closes_at' => '23:00',
        ];
    }

    $this->putJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/hours",
        ['schedule' => $schedule]
    )->assertOk()
        ->assertJsonCount(7, 'data');
});

it('does not expose unrelated users as eligible employees', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    User::factory()->create();

    outletWorkspaceLogin($this, $admin);

    $outlet = outletWorkspaceCreate($this, $hotel);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/eligible-employees"
    )->assertOk()
        ->assertJsonCount(0, 'data');
});

it('denies password-change restricted tokens', function () {
    $admin = outletWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    outletWorkspaceLogin($this, $admin, ['password:change']);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/options"
    )->assertForbidden();
});
