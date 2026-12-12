<?php

use App\Models\Hotel;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:')
        ->and(config('database.connections.sqlite.url'))->toBeEmpty();
});

function moduleThreeAdmin(TestCase $test): User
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

function moduleThreeToken(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): TestCase {
    app('auth')->forgetGuards();

    return $test->withToken(
        $user->createToken(
            'module-three-test',
            $abilities
        )->plainTextToken
    );
}

it('rejects unauthenticated access to role catalogs', function (): void {
    $this->getJson('/api/v1/roles')
        ->assertUnauthorized();

    $this->getJson('/api/v1/permissions')
        ->assertUnauthorized();
});

it('marks canonical roles as protected system roles', function (): void {
    $admin = moduleThreeAdmin($this);

    $response = moduleThreeToken($this, $admin)
        ->getJson('/api/v1/roles?per_page=100')
        ->assertOk()
        ->assertJsonPath('capabilities.can_create', false)
        ->assertJsonPath('capabilities.assignable_permissions', []);

    foreach ($response->json('data') as $role) {
        expect($role['is_system'])->toBeTrue()
            ->and($role['can_update'])->toBeFalse();
    }
});

it('returns the approved custom hotel permission allowlist', function (): void {
    $admin = moduleThreeAdmin($this);
    $hotel = Hotel::factory()->create();

    $response = moduleThreeToken($this, $admin)
        ->getJson("/api/v1/roles?hotel={$hotel->public_id}")
        ->assertOk()
        ->assertJsonPath('capabilities.can_create', true);

    expect($response->json('capabilities.assignable_permissions'))
        ->toEqualCanonicalizing([
            'hotels.view',
            'hotels.update',
            'hotels.settings.view',
            'hotels.settings.update',
            'hotels.members.view',
            'roles.view',
            'permissions.view',
        ]);
});

it('returns editable metadata for authorized custom roles', function (): void {
    $admin = moduleThreeAdmin($this);
    $hotel = Hotel::factory()->create();

    moduleThreeToken($this, $admin);

    $role = $this->postJson(
        "/api/v1/hotels/{$hotel->public_id}/roles",
        [
            'name' => 'Property Reviewer',
            'slug' => 'property_reviewer',
            'description' => 'Reviews authorized property information.',
            'permissions' => ['hotels.view'],
        ]
    )->assertSuccessful()->json('data.id');

    $response = $this->getJson(
        "/api/v1/roles?hotel={$hotel->public_id}&per_page=100"
    )->assertOk();

    $entry = collect($response->json('data'))
        ->firstWhere('id', $role);

    expect($entry)->not->toBeNull()
        ->and($entry['is_system'])->toBeFalse()
        ->and($entry['can_update'])->toBeTrue();
});

it('prevents system role modification through hotel endpoints', function (): void {
    $admin = moduleThreeAdmin($this);
    $hotel = Hotel::factory()->create();

    $role = Role::query()
        ->where('slug', 'employee')
        ->whereNull('hotel_id')
        ->firstOrFail();

    moduleThreeToken($this, $admin);

    $response = $this->patchJson(
        "/api/v1/hotels/{$hotel->public_id}/roles/{$role->public_id}",
        ['name' => 'Unauthorized modification']
    );

    expect($response->status())->toBeIn([403, 404]);

    expect($role->refresh()->name)->toBe('Employee');
});

it('does not allow a general manager to create custom roles', function (): void {
    moduleThreeAdmin($this);

    $hotel = Hotel::factory()->create();
    $manager = User::factory()->create();

    $hotel->organization->members()->forceCreate([
        'user_id' => $manager->id,
    ]);

    $hotel->members()->forceCreate([
        'user_id' => $manager->id,
        'organization_id' => $hotel->organization_id,
    ]);

    Role::query()
        ->where('slug', 'general_manager')
        ->whereNull('hotel_id')
        ->firstOrFail()
        ->assignments()
        ->forceCreate([
            'user_id' => $manager->id,
            'organization_id' => $hotel->organization_id,
            'hotel_id' => $hotel->id,
        ]);

    moduleThreeToken($this, $manager);

    $this->getJson("/api/v1/roles?hotel={$hotel->public_id}")
        ->assertOk()
        ->assertJsonPath('capabilities.can_create', false)
        ->assertJsonPath('capabilities.assignable_permissions', []);

    $this->postJson(
        "/api/v1/hotels/{$hotel->public_id}/roles",
        [
            'name' => 'Unauthorized Role',
            'slug' => 'unauthorized_role',
            'description' => 'Unauthorized custom role.',
            'permissions' => ['hotels.view'],
        ]
    )->assertForbidden();
});

it('prevents custom roles from granting permissions outside the allowlist', function (): void {
    $admin = moduleThreeAdmin($this);
    $hotel = Hotel::factory()->create();

    moduleThreeToken($this, $admin);

    $this->postJson(
        "/api/v1/hotels/{$hotel->public_id}/roles",
        [
            'name' => 'Unsafe Role',
            'slug' => 'unsafe_role',
            'description' => 'Tests permission escalation prevention.',
            'permissions' => ['organizations.suspend'],
        ]
    )->assertForbidden();

    $this->assertDatabaseMissing('roles', [
        'hotel_id' => $hotel->id,
        'slug' => 'unsafe_role',
    ]);
});

it('rejects password change restricted tokens from role management', function (): void {
    $admin = moduleThreeAdmin($this);

    moduleThreeToken(
        $this,
        $admin,
        ['password:change']
    )->getJson('/api/v1/roles')
        ->assertForbidden();
});
