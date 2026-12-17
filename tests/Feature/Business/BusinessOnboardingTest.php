<?php

use App\Models\BusinessProfile;
use App\Models\Hotel;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Modules\Business\Services\BusinessModuleAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))
        ->toBe(':memory:')
        ->and(config('database.connections.sqlite.url'))
        ->toBeEmpty();

    config([
        'irp_admin.name' => null,
        'irp_admin.email' => null,
        'irp_admin.password' => Str::random(24).'Aa1!',
    ]);

    $this->seed(DatabaseSeeder::class);
});

function businessTestAdmin(TestCase $test): TestCase
{
    $admin = User::query()
        ->where('email', 'admin@ashbhub.com')
        ->firstOrFail();

    app('auth')->forgetGuards();

    return $test->withToken(
        $admin->createToken('business-test', ['*'])
            ->plainTextToken
    );
}

function businessTestPayload(): array
{
    return [
        'name' => 'Test Restaurant',
        'business_type' => 'restaurant',
        'structure' => 'single_location',
        'location_name' => 'Main Branch',
        'country' => 'RW',
        'currency' => 'RWF',
        'timezone' => 'Africa/Kigali',
        'email' => 'restaurant@example.test',
        'phone' => '+250788000000',
        'address' => 'Kigali, Rwanda',
        'owner_name' => 'Restaurant Owner',
        'owner_email' => 'owner@example.test',
    ];
}

it('provisions a business location and secure owner account', function (): void {
    $response = businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        );

    $response->assertCreated();

    $business = BusinessProfile::query()->firstOrFail();
    $owner = User::query()
        ->where('email', 'owner@example.test')
        ->firstOrFail();

    $location = Hotel::query()
        ->where('organization_id', $business->organization_id)
        ->firstOrFail();

    expect($business->business_type)->toBe('restaurant')
        ->and($business->onboarding_status)->toBe('pending')
        ->and($owner->must_change_password)->toBeTrue()
        ->and($location->settings()->exists())->toBeTrue()
        ->and($owner->password)->not->toBeEmpty();

    $response->assertJsonPath('data.invitation_status', 'sent')
        ->assertJsonMissingPath('data.temporary_password');

    $this->assertDatabaseHas('organization_memberships', [
        'organization_id' => $business->organization_id,
        'user_id' => $owner->id,
        'status' => 'active',
    ]);

    $role = Role::query()
        ->where('slug', 'hotel_owner')
        ->where('scope', 'organization')
        ->firstOrFail();

    $this->assertDatabaseHas('user_roles', [
        'organization_id' => $business->organization_id,
        'user_id' => $owner->id,
        'role_id' => $role->id,
        'hotel_id' => null,
    ]);
});

it('rejects duplicate owner registration without creating another business', function (): void {
    businessTestAdmin($this)
        ->postJson('/api/v1/platform/businesses', businessTestPayload())
        ->assertCreated();

    $total = Organization::count();

    businessTestAdmin($this)
        ->postJson('/api/v1/platform/businesses', businessTestPayload())
        ->assertUnprocessable();

    expect(Organization::count())->toBe($total);
});

it('rejects business registration by unauthorized users', function (): void {
    $user = User::factory()->create([
        'status' => 'active',
        'must_change_password' => false,
    ]);

    app('auth')->forgetGuards();

    $this->withToken(
        $user->createToken('test', ['*'])->plainTextToken
    )->postJson(
        '/api/v1/platform/businesses',
        businessTestPayload()
    )->assertForbidden();
});

it('requires business onboarding and a logo before operational access', function (): void {
    Storage::fake('local');

    businessTestAdmin($this)
        ->postJson('/api/v1/platform/businesses', businessTestPayload())
        ->assertCreated();

    $profile = BusinessProfile::query()->firstOrFail();

    $owner = User::query()
        ->where('email', 'owner@example.test')
        ->firstOrFail();

    // Simulate successful mandatory password change.
    $owner->forceFill([
        'must_change_password' => false,
    ])->save();

    app('auth')->forgetGuards();

    $this->withToken(
        $owner->createToken('owner-test', ['*'])->plainTextToken
    );

    $root = '/api/v1/business-workspace/'.$profile->public_id;

    $this->getJson('/api/v1/hotels')
        ->assertForbidden()
        ->assertJsonPath('code', 'BUSINESS_ONBOARDING_REQUIRED');

    $this->getJson($root.'/profile')->assertOk();

    $this->postJson($root.'/complete')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['logo']);

    $this->post(
        $root.'/branding/logo',
        [
            'image' => UploadedFile::fake()
                ->image('logo.png', 300, 300),
        ],
        ['Accept' => 'application/json']
    )->assertOk();

    $this->postJson($root.'/complete')
        ->assertOk()
        ->assertJsonPath('data.onboarding_status', 'completed');

    $this->getJson($root.'/dashboard')->assertOk();

    $this->getJson('/api/v1/hotels')->assertOk();

    $this->getJson('/api/v1/platform/dashboard')
        ->assertForbidden();
});

it('prevents users from accessing another business profile', function (): void {
    businessTestAdmin($this)
        ->postJson('/api/v1/platform/businesses', businessTestPayload())
        ->assertCreated();

    $profile = BusinessProfile::query()->firstOrFail();

    $other = User::factory()->create([
        'status' => 'active',
        'must_change_password' => false,
    ]);

    app('auth')->forgetGuards();

    $this->withToken(
        $other->createToken('foreign-test', ['*'])->plainTextToken
    )->getJson(
        '/api/v1/business-workspace/'.$profile->public_id.'/profile'
    )->assertNotFound();
});

it('automatically creates an outlet for a restaurant', function (): void {
    $response = businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        );

    $response->assertCreated()
        ->assertJsonPath('data.outlet.name', 'Main Outlet')
        ->assertJsonPath('data.outlet.type', 'restaurant')
        ->assertJsonPath('data.outlet.status', 'active')
        ->assertJsonPath(
            'data.outlet.operational_status',
            'closed'
        );

    $profile = BusinessProfile::query()->firstOrFail();

    $location = Hotel::query()
        ->where('organization_id', $profile->organization_id)
        ->firstOrFail();

    $this->assertDatabaseHas('outlets', [
        'hotel_id' => $location->id,
        'type' => 'restaurant',
        'status' => 'active',
        'operational_status' => 'closed',
    ]);
});

it('does not automatically create an outlet for a hotel', function (): void {
    $payload = businessTestPayload();

    $payload['name'] = 'Test Hotel';
    $payload['business_type'] = 'hotel';

    businessTestAdmin($this)
        ->postJson('/api/v1/platform/businesses', $payload)
        ->assertCreated()
        ->assertJsonPath('data.outlet', null);

    $this->assertDatabaseCount('outlets', 0);
});

it('creates a takeaway outlet with dine-in disabled', function (): void {
    $payload = businessTestPayload();

    $payload['business_type'] = 'takeaway';

    businessTestAdmin($this)
        ->postJson('/api/v1/platform/businesses', $payload)
        ->assertCreated()
        ->assertJsonPath('data.outlet.type', 'takeaway');

    $this->assertDatabaseHas('outlets', [
        'type' => 'takeaway',
        'dine_in_enabled' => false,
        'takeaway_enabled' => true,
    ]);
});

it('identifies an ASHBHUB platform administrator workspace', function (): void {
    businessTestAdmin($this)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonFragment([
            'type' => 'platform',
            'next_action' => 'platform_dashboard',
            'requires_onboarding' => false,
        ]);
});

it('identifies a business owner requiring profile onboarding', function (): void {
    businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        )
        ->assertCreated();

    $profile = BusinessProfile::query()->firstOrFail();

    $owner = User::query()
        ->where('email', 'owner@example.test')
        ->firstOrFail();

    $owner->forceFill([
        'must_change_password' => false,
    ])->save();

    app('auth')->forgetGuards();

    $this->withToken(
        $owner->createToken('workspace-test', ['*'])
            ->plainTextToken
    )->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonFragment([
            'type' => 'business',
            'requires_onboarding' => true,
            'next_action' => 'complete_business_profile',
        ])
        ->assertJsonFragment([
            'public_id' => $profile->public_id,
            'onboarding_status' => 'pending',
        ]);
});

it('prioritizes mandatory password change before business onboarding', function (): void {
    businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        )
        ->assertCreated();

    $owner = User::query()
        ->where('email', 'owner@example.test')
        ->firstOrFail();

    app('auth')->forgetGuards();

    $this->withToken(
        $owner->createToken(
            'password-change-test',
            ['password:change']
        )->plainTextToken
    )->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonFragment([
            'type' => 'restricted',
            'requires_password_change' => true,
            'next_action' => 'change_password',
        ]);
});

it('tracks business invitation delivery attempts', function (): void {
    businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        )
        ->assertCreated();

    $profile = BusinessProfile::query()->firstOrFail();

    expect($profile->invitation_status)->toBe('sent')
        ->and($profile->invitation_attempts)->toBe(1)
        ->and($profile->invitation_sent_at)->not->toBeNull()
        ->and($profile->owner_user_id)->not->toBeNull();

    $url = '/api/v1/platform/businesses/'
        .$profile->public_id.'/invitation';

    businessTestAdmin($this)
        ->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.invitation_status', 'sent')
        ->assertJsonPath('data.attempts', 1);

    businessTestAdmin($this)
        ->postJson($url.'/resend')
        ->assertStatus(429);

    $this->travel(2)->hours();

    businessTestAdmin($this)
        ->postJson($url.'/resend')
        ->assertOk()
        ->assertJsonPath('data.invitation_status', 'sent')
        ->assertJsonPath('data.attempts', 2);

    $this->travelBack();
});

it('allows platform administrators to configure business modules', function (): void {
    businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        )
        ->assertCreated();

    $profile = BusinessProfile::query()->firstOrFail();

    $url = '/api/v1/platform/businesses/'
        .$profile->public_id.'/modules';

    businessTestAdmin($this)
        ->getJson($url)
        ->assertOk();

    businessTestAdmin($this)
        ->patchJson($url, [
            'enabled_modules' => ['outlets', 'tables'],
        ])
        ->assertOk()
        ->assertJsonPath(
            'data.enabled_modules',
            ['outlets', 'tables']
        );

    expect(
        $profile->refresh()->enabled_modules
    )->toBe(['outlets', 'tables']);

    businessTestAdmin($this)
        ->patchJson($url, [
            'enabled_modules' => ['nonexistent_module'],
        ])->assertUnprocessable();
});

it('removes permissions for disabled business modules', function (): void {
    businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        )
        ->assertCreated();

    $profile = BusinessProfile::query()->firstOrFail();

    $profile->forceFill([
        'enabled_modules' => ['outlets'],
        'onboarding_status' => 'completed',
        'onboarding_completed_at' => now(),
    ])->save();

    $service = app(
        BusinessModuleAccess::class
    );

    $permissions = $service->filterPermissions(
        $profile->organization_id,
        collect([
            'outlets.view',
            'tables.view',
            'menus.view',
            'hotels.view',
        ])
    );

    expect($permissions->all())->toBe([
        'outlets.view',
        'hotels.view',
    ]);
});

it('prevents business owners from changing platform module configuration', function (): void {
    businessTestAdmin($this)
        ->postJson(
            '/api/v1/platform/businesses',
            businessTestPayload()
        )
        ->assertCreated();

    $profile = BusinessProfile::query()->firstOrFail();

    $profile->forceFill([
        'onboarding_status' => 'completed',
        'onboarding_completed_at' => now(),
    ])->save();

    $owner = User::query()
        ->findOrFail($profile->owner_user_id);

    $owner->forceFill([
        'must_change_password' => false,
    ])->save();

    app('auth')->forgetGuards();

    $this->withToken(
        $owner->createToken('module-security-test', ['*'])
            ->plainTextToken
    )->patchJson(
        '/api/v1/platform/businesses/'
        .$profile->public_id.'/modules',
        ['enabled_modules' => ['outlets']]
    )->assertForbidden();
});

it('lets the seeded administrator sign in, view statistics and revoke the session', function (): void {
    $login = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@ashbhub.com',
        'password' => config('irp_admin.password'),
    ])->assertOk();

    $this->withToken($login->json('data.access_token'));
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/platform/dashboard')
        ->assertOk()
        ->assertJsonStructure(['data' => ['total_businesses', 'total_locations', 'total_users']]);

    app('auth')->forgetGuards();
    $this->postJson('/api/v1/auth/logout')->assertOk();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/platform/dashboard')->assertUnauthorized();
});
