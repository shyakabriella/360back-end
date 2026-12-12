<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:')
        ->and(config('database.connections.sqlite.url'))->toBeEmpty();
});

function moduleThreeAccountAdmin(TestCase $test): User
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

function moduleThreeAccountToken(
    TestCase $test,
    User $user,
    array $abilities = ['*']
): TestCase {
    app('auth')->forgetGuards();

    return $test->withToken(
        $user->createToken(
            'module-three-account-test',
            $abilities
        )->plainTextToken
    );
}

function moduleThreeAccountPayload(
    string $email = 'new-user@example.test'
): array {
    $password = Str::random(24).'Aa1!';

    return [
        'name' => 'New Account',
        'email' => $email,
        'password' => $password,
        'password_confirmation' => $password,
    ];
}

it('rejects guest access to account management', function (): void {
    $this->getJson('/api/v1/users')
        ->assertUnauthorized();

    $this->postJson('/api/v1/users', moduleThreeAccountPayload())
        ->assertUnauthorized();

    $this->patchJson('/api/v1/users/1/suspend')
        ->assertUnauthorized();
});

it('creates a secure account with no automatic grants', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    moduleThreeAccountToken($this, $admin);

    $payload = moduleThreeAccountPayload(
        'NEW-USER@EXAMPLE.TEST'
    );

    $response = $this->postJson('/api/v1/users', $payload)
        ->assertCreated()
        ->assertJsonPath('data.email', 'new-user@example.test')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.is_platform_account', false)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.remember_token')
        ->assertJsonMissingPath('data.access_token');

    $user = User::query()
        ->findOrFail($response->json('data.id'));

    expect(Hash::check($payload['password'], $user->password))
        ->toBeTrue();

    $this->assertDatabaseMissing('user_roles', [
        'user_id' => $user->id,
    ]);

    $this->assertDatabaseMissing('organization_memberships', [
        'user_id' => $user->id,
    ]);

    $this->assertDatabaseMissing('hotel_memberships', [
        'user_id' => $user->id,
    ]);

    $this->assertDatabaseHas('module_one_audits', [
        'actor_id' => $admin->id,
        'action' => 'user.account.created',
        'subject' => (string) $user->id,
    ]);
});

it('rejects duplicate email addresses', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    moduleThreeAccountToken($this, $admin);

    $this->postJson(
        '/api/v1/users',
        moduleThreeAccountPayload('ADMIN@ASHBHUB.COM')
    )->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects weak passwords and empty names', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    moduleThreeAccountToken($this, $admin);

    $payload = moduleThreeAccountPayload();

    $payload['name'] = '   ';
    $payload['password'] = '123';
    $payload['password_confirmation'] = '123';

    $this->postJson('/api/v1/users', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'password']);
});

it('rejects direct role and tenant privilege assignment', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    moduleThreeAccountToken($this, $admin);

    $payload = [
        ...moduleThreeAccountPayload(),
        'roles' => ['super_admin'],
        'organization_id' => 1,
        'hotel_id' => 1,
        'must_change_password' => false,
    ];

    $this->postJson('/api/v1/users', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'roles',
            'organization_id',
            'hotel_id',
            'must_change_password',
        ]);

    $this->assertDatabaseCount('users', 1);
});

it('supports account listing searching and pagination', function (): void {
    $admin = moduleThreeAccountAdmin($this);

    $user = User::factory()->create([
        'name' => 'Unique Search Account',
    ]);

    moduleThreeAccountToken($this, $admin);

    $this->getJson('/api/v1/users?search=Unique%20Search&per_page=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $user->id)
        ->assertJsonMissingPath('data.0.password')
        ->assertJsonMissingPath('data.0.remember_token');

    $this->getJson("/api/v1/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('allows authorized account name changes', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    $user = User::factory()->create();

    moduleThreeAccountToken($this, $admin);

    $this->patchJson("/api/v1/users/{$user->id}", [
        'name' => 'Updated Account Name',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Updated Account Name');

    expect($user->refresh()->name)
        ->toBe('Updated Account Name');

    $this->assertDatabaseHas('module_one_audits', [
        'actor_id' => $admin->id,
        'action' => 'user.account.updated',
        'subject' => (string) $user->id,
    ]);
});

it('prevents unauthorized credential changes through profile editing', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    $user = User::factory()->create();

    moduleThreeAccountToken($this, $admin);

    $this->patchJson("/api/v1/users/{$user->id}", [
        'name' => 'Example Account',
        'email' => 'changed@example.test',
        'password' => 'UnauthorizedPassword123!',
        'roles' => ['super_admin'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'email',
            'password',
            'roles',
        ]);
});

it('suspends accounts and revokes every authentication token', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    $user = User::factory()->create();

    $oldToken = $user->createToken(
        'old-device',
        ['*']
    )->plainTextToken;

    $user->createToken('second-device', ['*']);

    moduleThreeAccountToken($this, $admin);

    $this->patchJson("/api/v1/users/{$user->id}/suspend")
        ->assertOk()
        ->assertJsonPath('data.status', 'suspended');

    expect($user->refresh()->status)->toBe('suspended');

    expect($user->tokens()->count())->toBe(0);

    $this->assertDatabaseHas('module_one_audits', [
        'actor_id' => $admin->id,
        'action' => 'user.account.suspended',
        'subject' => (string) $user->id,
    ]);

    app('auth')->forgetGuards();

    $this->withToken($oldToken)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();
});

it('reactivates accounts without restoring revoked sessions', function (): void {
    $admin = moduleThreeAccountAdmin($this);

    $user = User::factory()->create([
        'status' => 'suspended',
    ]);

    moduleThreeAccountToken($this, $admin);

    $this->patchJson("/api/v1/users/{$user->id}/activate")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');

    expect($user->refresh()->status)->toBe('active');
    expect($user->tokens()->count())->toBe(0);

    $this->assertDatabaseHas('module_one_audits', [
        'actor_id' => $admin->id,
        'action' => 'user.account.activated',
        'subject' => (string) $user->id,
    ]);
});

it('protects the administrator from self suspension', function (): void {
    $admin = moduleThreeAccountAdmin($this);

    moduleThreeAccountToken($this, $admin);

    $this->patchJson("/api/v1/users/{$admin->id}/suspend")
        ->assertForbidden();

    $this->patchJson("/api/v1/users/{$admin->id}", [
        'name' => 'Unauthorized Admin Change',
    ])->assertForbidden();

    expect($admin->refresh()->status)->toBe('active');
});

it('protects other platform accounts from ordinary management', function (): void {
    $admin = moduleThreeAccountAdmin($this);
    $support = User::factory()->create();

    Role::query()
        ->where('slug', 'platform_support')
        ->whereNull('hotel_id')
        ->firstOrFail()
        ->assignments()
        ->forceCreate([
            'user_id' => $support->id,
        ]);

    moduleThreeAccountToken($this, $admin);

    $this->patchJson("/api/v1/users/{$support->id}/suspend")
        ->assertForbidden();

    expect($support->refresh()->status)->toBe('active');
});

it('denies global account access to ordinary users', function (): void {
    moduleThreeAccountAdmin($this);

    $user = User::factory()->create();

    moduleThreeAccountToken($this, $user);

    $this->getJson('/api/v1/users')
        ->assertForbidden();

    $this->postJson('/api/v1/users', moduleThreeAccountPayload())
        ->assertForbidden();
});

it('denies account management to platform support', function (): void {
    moduleThreeAccountAdmin($this);

    $support = User::factory()->create();

    Role::query()
        ->where('slug', 'platform_support')
        ->whereNull('hotel_id')
        ->firstOrFail()
        ->assignments()
        ->forceCreate([
            'user_id' => $support->id,
        ]);

    moduleThreeAccountToken($this, $support);

    $this->getJson('/api/v1/users')
        ->assertForbidden();
});

it('denies account management to restricted tokens', function (): void {
    $admin = moduleThreeAccountAdmin($this);

    moduleThreeAccountToken(
        $this,
        $admin,
        ['module01']
    );

    $this->getJson('/api/v1/users')
        ->assertForbidden();

    moduleThreeAccountToken(
        $this,
        $admin,
        ['password:change']
    );

    $this->getJson('/api/v1/users')
        ->assertForbidden();
});

it('requires newly created users to change their password', function (): void {
    $admin = moduleThreeAccountAdmin($this);

    moduleThreeAccountToken($this, $admin);

    $payload = moduleThreeAccountPayload();

    $this->postJson('/api/v1/users', $payload)
        ->assertCreated();

    app('auth')->forgetGuards();

    $login = $this->withHeaders([
        'Authorization' => '',
    ])->postJson('/api/v1/auth/login', [
        'email' => $payload['email'],
        'password' => $payload['password'],
        'device_name' => 'New Account Test',
    ])->assertOk()
        ->assertJsonPath('data.user.must_change_password', true);

    app('auth')->forgetGuards();

    $this->withToken($login->json('data.access_token'))
        ->getJson('/api/v1/hotels')
        ->assertForbidden();
});
