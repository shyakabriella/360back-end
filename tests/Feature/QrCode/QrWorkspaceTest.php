<?php

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');
    expect(config('database.connections.sqlite.url'))->toBeEmpty();
});

function qrWorkspaceAdmin(
    TestCase $test,
    bool $grantQr = true
): User {
    config([
        'irp_admin.name' => null,
        'irp_admin.email' => null,
        'irp_admin.password' => Str::random(24).'Aa1!',
    ]);

    $test->seed(DatabaseSeeder::class);

    if ($grantQr) {
        $role = Role::query()
            ->where('slug', 'super_admin')
            ->firstOrFail();

        $permissions = Permission::query()
            ->where('slug', 'like', 'qr-codes.%')
            ->pluck('id');

        foreach ($permissions as $permission) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'permission_id' => $permission,
            ]);
        }
    }

    return User::query()
        ->where('email', 'admin@ashbhub.com')
        ->firstOrFail();
}

function qrWorkspaceLogin(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): void {
    app('auth')->forgetGuards();

    $test->withToken(
        $user->createToken(
            'qr-workspace-test',
            $abilities
        )->plainTextToken
    );
}

function qrWorkspaceOutlet(
    TestCase $test,
    Hotel $hotel,
    string $code = 'QR01'
): Outlet {
    $response = $test->postJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets",
        [
            'name' => 'QR Test Restaurant '.$code,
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

it('requires authentication for qr workspace access', function () {
    $hotel = Hotel::factory()->create();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/qr-workspace/outlets"
    )->assertUnauthorized();
});

it('returns authorized hotel outlets', function () {
    $admin = qrWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    qrWorkspaceLogin($this, $admin);

    $outlet = qrWorkspaceOutlet($this, $hotel, 'QR01');

    qrWorkspaceOutlet($this, $other, 'QR02');

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/qr-workspace/outlets"
    )->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath(
            'data.0.public_id',
            $outlet->public_id
        );
});

it('returns qr workspace permissions and configuration', function () {
    $admin = qrWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    qrWorkspaceLogin($this, $admin);

    $outlet = qrWorkspaceOutlet($this, $hotel);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/qr-workspace/options"
    )->assertOk()
        ->assertJsonPath(
            'data.hotel.public_id',
            $hotel->public_id
        )
        ->assertJsonPath(
            'data.outlet.public_id',
            $outlet->public_id
        );

    expect($response->json('data.permissions'))
        ->toHaveCount(8);
});

it('returns an empty table directory for a new outlet', function () {
    $admin = qrWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    qrWorkspaceLogin($this, $admin);

    $outlet = qrWorkspaceOutlet($this, $hotel);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/qr-workspace/tables"
    )->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);
});

it('prevents cross-hotel qr workspace access', function () {
    $admin = qrWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    qrWorkspaceLogin($this, $admin);

    $outlet = qrWorkspaceOutlet($this, $other);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/qr-workspace/options"
    )->assertNotFound();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/outlets/{$outlet->public_id}/qr-workspace/tables"
    )->assertNotFound();
});

it('denies users without qr permissions', function () {
    qrWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    $user = User::factory()->create();

    qrWorkspaceLogin($this, $user);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/qr-workspace/outlets"
    );

    expect($response->status())->toBeIn([403, 404]);
});

it('rejects password-change restricted tokens', function () {
    $admin = qrWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();

    qrWorkspaceLogin(
        $this,
        $admin,
        ['password:change']
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/qr-workspace/outlets"
    )->assertForbidden();
});
