<?php

use App\Models\LoginActivity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);
beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')->and(config('database.connections.sqlite.database'))->toBe(':memory:')->and(config('database.connections.sqlite.url'))->toBeEmpty();
});
it('limits edits to the owner and requires proof for email changes', function (): void {
    $user = User::factory()->create(['password' => 'OriginalPass!123']);
    $other = User::factory()->create();
    $this->patchJson('/api/v1/auth/me', [])->assertUnauthorized();
    app('auth')->forgetGuards();
    $this->withToken($user->createToken('browser')->plainTextToken);
    $payload = ['name' => 'Updated Name', 'email' => 'new@example.test'];
    $this->patchJson('/api/v1/auth/me', $payload + ['status' => 'active', 'role' => 'admin'])->assertInvalid(['role', 'status', 'current_password']);
    $this->patchJson('/api/v1/auth/me', $payload + ['current_password' => 'wrong'])->assertInvalid('current_password');
    $this->patchJson('/api/v1/auth/me', $payload + ['current_password' => 'OriginalPass!123', 'id' => $other->id])->assertOk();
    expect($user->fresh()->email)->toBe($payload['email'])->and($user->fresh()->email_verified_at)->toBeNull()->and($other->fresh()->name)->toBe($other->name);
});
it('validates photos and privately stores only the signed in user thumbnail', function (): void {
    Storage::fake('local');
    $user = User::factory()->create();
    $this->withToken($user->createToken('browser')->plainTextToken);
    $url = '/api/v1/auth/me/photo';
    $this->postJson($url, ['photo' => UploadedFile::fake()->create('file.svg', 1, 'image/svg+xml')])->assertInvalid('photo');
    $this->postJson($url, ['photo' => UploadedFile::fake()->image('large.png')->size(2049)])->assertInvalid('photo');
    $this->postJson($url, ['photo' => UploadedFile::fake()->image('avatar.png')])->assertOk();
    Storage::disk('local')->assertExists($user->profilePhotoPath());
    expect($this->getJson('/api/v1/auth/me')->assertOk()->json('data.photo'))->toStartWith('data:image/jpeg;base64,');
    $this->deleteJson($url)->assertOk();
    Storage::disk('local')->assertMissing($user->profilePhotoPath());
});
it('filters history by owner and result without disclosing internal fields', function (): void {
    $user = User::factory()->create();
    foreach ([$user, User::factory()->create()] as $owner) {
        foreach ([true, false] as $ok) {
            LoginActivity::create(['user_id' => $owner->id, 'event' => 'login', 'successful' => $ok, 'failure_reason' => 'internal']);
        }
    }
    $this->withToken($user->createToken('browser')->plainTextToken)->getJson('/api/v1/auth/login-history?result=failed')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.successful', false)->assertJsonMissingPath('data.data.0.failure_reason');
});
it('excludes expired sessions and revokes only owned devices', function (): void {
    $user = User::factory()->create();
    $current = $user->createToken('current');
    $user->createToken('expired', ['*'], now()->subMinute());
    $id = $user->createToken('tablet')->accessToken->id;
    $user->createToken('other');
    $other = User::factory()->create();
    $other->createToken('private');
    $this->withToken($current->plainTextToken)->getJson('/api/v1/auth/sessions')->assertJsonPath('data.total', 3)->assertJsonMissingPath('data.data.0.token');
    $this->deleteJson('/api/v1/auth/sessions/'.$id)->assertOk();
    expect($user->tokens()->whereKey($id)->exists())->toBeFalse();
    $this->deleteJson('/api/v1/auth/sessions/others')->assertOk();
    expect($user->tokens()->sole()->id)->toBe($current->accessToken->id)->and($other->tokens()->count())->toBe(1);
});
it('rejects expired access tokens', function (): void {
    $this->withToken(User::factory()->create()->createToken('expired', ['*'], now()->subMinute())->plainTextToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
});
it('rejects restricted tokens on account updates', function (): void {
    $user = User::factory()->create(['must_change_password' => true]);
    $this->withToken($user->createToken('limited', ['password:change'])->plainTextToken)->patchJson('/api/v1/auth/me', ['name' => 'Edited', 'email' => $user->email])->assertForbidden();
});
it('rejects expired and reused password links', function (): void {
    $user = User::factory()->create();
    $data = ['email' => $user->email, 'password' => 'NewPassword!2345', 'password_confirmation' => 'NewPassword!2345'];
    $expired = Password::broker()->createToken($user);
    $this->travel(61)->minutes();
    $url = '/api/v1/auth/reset-password';
    $this->postJson($url, $data + ['token' => $expired])->assertUnprocessable();
    $data['token'] = Password::broker()->createToken($user);
    $this->postJson($url, $data)->assertOk();
    $data['password'] = $data['password_confirmation'] = 'Different!234567';
    $this->postJson($url, $data)->assertUnprocessable();
});
it('returns identical forgot responses and rate limits attempts', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    $url = '/api/v1/auth/forgot-password';
    $r = $this->postJson($url, ['email' => $user->email])->assertOk();
    $this->postJson($url, ['email' => 'unknown@example.test'])->assertExactJson($r->json());
    Notification::assertCount(1);
    $this->postJson($url, ['email' => $user->email])->assertOk();
    $this->postJson($url, ['email' => $user->email])->assertTooManyRequests();
});
it('retains access to all dashboard endpoints for platform administrators', function (): void {
    config(['irp_admin.name' => null, 'irp_admin.email' => null, 'irp_admin.password' => Str::random(24).'Aa1!']);
    $this->seed(DatabaseSeeder::class);
    $admin = User::where('email', 'admin@ashbhub.com')->firstOrFail();
    $this->withToken($admin->createToken('dashboard')->plainTextToken);
    foreach (['', '/statistics', '/charts', '/recent-businesses?limit=10', '/activities?limit=10'] as $path) {
        $this->getJson('/api/v1/platform/dashboard'.$path)->assertOk()->assertJsonStructure(['data']);
    }
});
