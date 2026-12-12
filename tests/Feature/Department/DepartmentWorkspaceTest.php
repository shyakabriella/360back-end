<?php

use App\Models\Hotel;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

function departmentWorkspaceAdmin(TestCase $test): User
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

function departmentWorkspaceLogin(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): void {
    app('auth')->forgetGuards();

    $test->withToken(
        $user->createToken(
            'department-workspace-test',
            $abilities
        )->plainTextToken
    );
}

it('requires authentication for the department workspace', function (): void {
    $this->getJson(
        '/api/v1/hotels/'.Str::ulid().'/department-workspace'
    )->assertUnauthorized();
});

it('returns authorized department permissions and templates', function (): void {
    $admin = departmentWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    departmentWorkspaceLogin($this, $admin);

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/department-workspace"
    )->assertOk()
        ->assertJsonPath('data.hotel.id', $hotel->public_id)
        ->assertJsonPath('data.stats.total', 0)
        ->assertJsonCount(16, 'data.templates')
        ->assertJsonCount(0, 'data.departments.data');
});

it('returns department records created through the existing API', function (): void {
    $admin = departmentWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    departmentWorkspaceLogin($this, $admin);

    $this->postJson(
        "/api/v1/hotels/{$hotel->public_id}/departments",
        [
            'name' => 'Engineering',
            'code' => 'ENG',
            'description' => 'Engineering operations.',
        ]
    )->assertSuccessful();

    $department = DB::table('departments')
        ->where('hotel_id', $hotel->id)
        ->where('code', 'ENG')
        ->first();

    expect($department)->not->toBeNull();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/department-workspace?department={$department->public_id}"
    )->assertOk()
        ->assertJsonPath('data.stats.total', 1)
        ->assertJsonPath('data.selected.name', 'Engineering')
        ->assertJsonCount(0, 'data.members.data')
        ->assertJsonCount(0, 'data.managers.data');
});

it('does not expose departments belonging to another hotel', function (): void {
    $admin = departmentWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();

    departmentWorkspaceLogin($this, $admin);

    $this->postJson(
        "/api/v1/hotels/{$other->public_id}/departments",
        [
            'name' => 'Private Department',
            'code' => 'PVT',
        ]
    )->assertSuccessful();

    $department = DB::table('departments')
        ->where('hotel_id', $other->id)
        ->first();

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/department-workspace?department={$department->public_id}"
    )->assertNotFound();
});

it('denies users without department permissions', function (): void {
    departmentWorkspaceAdmin($this);

    $hotel = Hotel::factory()->create();
    $user = User::factory()->create();

    departmentWorkspaceLogin($this, $user);

    $response = $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/department-workspace"
    );

    expect($response->status())->toBeIn([403, 404]);
});

it('denies password change restricted tokens', function (): void {
    $admin = departmentWorkspaceAdmin($this);
    $hotel = Hotel::factory()->create();

    departmentWorkspaceLogin(
        $this,
        $admin,
        ['password:change']
    );

    $this->getJson(
        "/api/v1/hotels/{$hotel->public_id}/department-workspace"
    )->assertForbidden();
});
