<?php

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletServiceArea;
use App\Models\OutletTable;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:')
        ->and(config('database.connections.sqlite.url'))->toBeEmpty();
});

function integrationAdmin(TestCase $test): User
{
    config(['irp_admin.name' => null, 'irp_admin.email' => null, 'irp_admin.password' => Str::random(24).'Aa1!']);
    $test->seed(DatabaseSeeder::class);

    return User::query()->where('email', 'admin@ashbhub.com')->firstOrFail();
}

function integrationToken(TestCase $test, User $user, array $abilities = ['*']): TestCase
{
    app('auth')->forgetGuards();

    return $test->withToken($user->createToken('integration', $abilities)->plainTextToken);
}

function integrationMember(Hotel $hotel, string $roleSlug): array
{
    $user = User::factory()->create();
    $hotel->organization->members()->forceCreate(['user_id' => $user->id]);
    $member = $hotel->members()->forceCreate(['organization_id' => $hotel->organization_id, 'user_id' => $user->id]);
    Role::query()->where('slug', $roleSlug)->whereNull('hotel_id')->firstOrFail()->assignments()->forceCreate([
        'user_id' => $user->id, 'organization_id' => $hotel->organization_id, 'hotel_id' => $hotel->id,
    ]);

    return [$user, $member];
}

it('selects only an active authorized hotel and keeps limited tokens within their abilities', function (): void {
    $admin = integrationAdmin($this);
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();
    [$user, $membership] = integrationMember($hotel, 'employee');
    $token = $user->createToken('hotel access', ['module01']);
    $root = '/api/v1/auth/hotels';

    $this->withToken($token->plainTextToken)->getJson($root)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $hotel->public_id);
    $this->postJson("{$root}/{$other->public_id}/select")->assertNotFound();
    $this->postJson("{$root}/{$hotel->public_id}/select")->assertOk()
        ->assertJsonPath('data.roles.0.slug', 'employee')
        ->assertJsonPath('data.permissions', ['hotels.view'])
        ->assertJsonPath('data.membership.hotel', $membership->public_id)
        ->assertJsonMissingPath('data.user');
    $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->accessToken->id, 'selected_hotel_id' => $hotel->id]);
    app('auth')->forgetGuards();
    $this->getJson($root)->assertJsonPath('selected_hotel', $hotel->public_id);
    $this->getJson("/api/v1/hotels/{$hotel->public_id}/departments")->assertForbidden();

    integrationToken($this, $admin, ['password:change'])->getJson($root)->assertForbidden();
    $this->getJson('/api/v1/hotels')->assertForbidden();
    $admin->forceFill(['must_change_password' => true])->save();
    integrationToken($this, $admin)->getJson($root)->assertForbidden();

    $hotel->organization->forceFill(['status' => 'suspended'])->save();
    integrationToken($this, $user)->postJson("{$root}/{$hotel->public_id}/select")->assertNotFound();
    $this->getJson($root)->assertJsonPath('selected_hotel', null);
    $user->forceFill(['status' => 'suspended'])->save();
    integrationToken($this, $user)->getJson($root)->assertForbidden();
});

it('shares basic and category settings and isolates flags, resets and audit history by hotel', function (): void {
    $admin = integrationAdmin($this);
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();
    integrationToken($this, $admin);
    $base = "/api/v1/hotels/{$hotel->public_id}";

    $this->patchJson("{$base}/settings", ['currency' => 'USD', 'tax_rate' => 12.25, 'operations' => ['accepts_orders' => true]])
        ->assertOk();
    $this->getJson("{$base}/configuration/general")->assertOk()->assertJsonPath('data.currency', 'USD');
    $this->getJson("{$base}/configuration/billing")->assertOk()->assertJsonPath('data.tax_percentage', 12.25);
    $this->patchJson("{$base}/configuration/billing", ['settings' => ['tax_percentage' => 17.5, 'prices_include_tax' => false]])
        ->assertOk()->assertJsonPath('data.tax_percentage', 17.5);
    $this->getJson("{$base}/settings")->assertOk()->assertJsonPath('data.tax_rate', '17.50')
        ->assertJsonPath('data.operations.accepts_orders', true)->assertJsonPath('data.operations.prices_include_tax', false);
    $this->getJson("/api/v1/hotels/{$other->public_id}/configuration/general")->assertJsonPath('data.currency', 'RWF');
    $this->postJson("{$base}/configuration/billing/reset")->assertOk();
    $this->getJson("{$base}/settings")->assertJsonPath('data.tax_rate', '0.00')->assertJsonPath('data.operations.accepts_orders', true);
    $this->assertDatabaseHas('module_one_audits', ['actor_id' => $admin->id, 'subject' => $hotel->public_id, 'action' => 'hotel.configuration.reset']);
    $this->assertDatabaseCount('hotel_settings', 2);

    [$manager] = integrationMember($hotel, 'operations_manager');
    integrationToken($this, $manager);
    $this->getJson("{$base}/configuration")->assertOk()->assertJsonMissingPath('data.payroll');
    $this->getJson("{$base}/configuration/payroll")->assertForbidden();
    $this->patchJson("/api/v1/hotels/{$other->public_id}/configuration/general", ['settings' => ['currency' => 'USD']])->assertNotFound();
});

it('scopes department and outlet assignments and revokes them when hotel membership ends', function (): void {
    $admin = integrationAdmin($this);
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();
    [$employee, $membership] = integrationMember($hotel, 'waiter');
    $outsider = User::factory()->create();
    integrationToken($this, $admin);
    $base = "/api/v1/hotels/{$hotel->public_id}";

    $this->getJson('/api/v1/department-templates')->assertOk();
    $parent = $this->postJson("{$base}/departments", ['name' => 'Operations', 'code' => 'OPS'])->assertSuccessful()->json('data.public_id');
    $child = $this->postJson("{$base}/departments", ['name' => 'Kitchen', 'code' => 'KIT', 'parent_public_id' => $parent])
        ->assertSuccessful()->json('data.public_id');
    $this->patchJson("{$base}/departments/{$parent}", ['parent_public_id' => $child])->assertUnprocessable();
    $this->getJson("/api/v1/hotels/{$other->public_id}/departments/{$child}")->assertNotFound();
    $this->postJson("{$base}/departments/{$child}/members", ['user_id' => $outsider->id])->assertUnprocessable();
    $this->postJson("{$base}/departments/{$child}/managers", ['user_id' => $employee->id])->assertUnprocessable();
    $this->postJson("{$base}/departments/{$child}/members", ['user_id' => $employee->id])->assertSuccessful();
    $this->postJson("{$base}/departments/{$child}/managers", ['user_id' => $employee->id])->assertSuccessful();

    $outlet = $this->postJson("{$base}/outlets", ['name' => 'Restaurant', 'code' => 'RES', 'type' => 'restaurant', 'department_public_id' => $child])
        ->assertCreated()->json('data.public_id');
    $otherOutlet = $this->postJson("{$base}/outlets", ['name' => 'Other Restaurant', 'code' => 'OTH', 'type' => 'restaurant'])
        ->assertCreated()->json('data.public_id');
    $this->postJson("{$base}/outlets/{$outlet}/members", ['user_id' => $employee->id, 'assignment_type' => 'employee'])->assertSuccessful();
    integrationToken($this, $employee);
    $this->getJson("{$base}/outlets")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.public_id', $outlet);
    $this->getJson("{$base}/outlets/{$otherOutlet}/tables")->assertNotFound();
    $this->getJson("{$base}/outlets/{$outlet}/tables")->assertOk();

    integrationToken($this, $admin)->deleteJson("{$base}/members/{$membership->public_id}")->assertNoContent();
    foreach (['department_memberships', 'department_managers', 'outlet_memberships'] as $table) {
        $this->assertDatabaseHas($table, ['user_id' => $employee->id, 'status' => 'inactive']);
    }
    integrationToken($this, $employee)->getJson("{$base}/outlets")->assertNotFound();
});

it('persists outlet facilities and hours and enforces table ownership in the API and database', function (): void {
    $admin = integrationAdmin($this);
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();
    integrationToken($this, $admin);
    $base = "/api/v1/hotels/{$hotel->public_id}";
    $outlet = $this->postJson("{$base}/outlets", ['name' => 'Dining Room', 'code' => 'DR', 'type' => 'restaurant'])
        ->assertCreated()->json('data.public_id');
    $root = "{$base}/outlets/{$outlet}";
    $this->getJson("/api/v1/hotels/{$other->public_id}/outlets/{$outlet}")->assertNotFound();

    $areaType = array_key_first(config('outlets.area_types'));
    $stationType = array_key_first(config('outlets.station_types'));
    $this->postJson("{$root}/areas", ['name' => 'Terrace', 'code' => 'TR', 'type' => $areaType])->assertSuccessful();
    $area = OutletServiceArea::query()->where('code', 'TR')->firstOrFail();
    $this->postJson("{$root}/stations", ['name' => 'Prep', 'code' => 'PR', 'type' => $stationType])->assertSuccessful();
    $schedule = array_map(fn (int $day) => ['day_of_week' => $day, 'is_closed' => false, 'is_open_24_hours' => true], range(1, 7));
    $this->putJson("{$root}/hours", ['schedule' => $schedule])->assertOk();
    $this->getJson("{$root}/hours")->assertOk()->assertJsonCount(7, 'data');

    $table = $this->postJson("{$root}/tables", ['name' => 'Table One', 'code' => 'T1', 'capacity' => 4, 'service_area_public_id' => $area->public_id])
        ->assertCreated()->json('data.public_id');
    $this->getJson("{$root}/tables/{$table}")->assertOk();
    $this->postJson("{$root}/open")->assertOk();
    $this->postJson("{$root}/close")->assertOk();
    $this->assertDatabaseHas('module_one_audits', ['subject' => $hotel->public_id, 'action' => 'hotel.module.mutation']);

    $persistedOutlet = Outlet::query()->where('public_id', $outlet)->firstOrFail();
    expect(fn () => OutletTable::query()->forceCreate([
        'hotel_id' => $other->id, 'outlet_id' => $persistedOutlet->id,
        'name' => 'Mismatch', 'code' => 'BAD', 'capacity' => 2,
    ]))->toThrow(QueryException::class);

    $sibling = $this->postJson("{$base}/outlets", ['name' => 'Second Room', 'code' => 'SR', 'type' => 'restaurant'])
        ->assertCreated()->json('data.public_id');
    $siblingOutlet = Outlet::query()->where('public_id', $sibling)->firstOrFail();
    expect(fn () => OutletTable::query()->forceCreate([
        'hotel_id' => $hotel->id, 'outlet_id' => $siblingOutlet->id, 'service_area_id' => $area->id,
        'name' => 'Wrong area', 'code' => 'BAD-AREA', 'capacity' => 2,
    ]))->toThrow(QueryException::class);
});
