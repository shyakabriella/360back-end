<?php

namespace Tests\Feature\Authentication;

use App\Models\User;
use App\Modules\Authentication\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshIsolatedDatabase;
    }

    private const PASSWORD = 'TestPassword@2026!';

    public function refreshDatabase()
    {
        if (
            config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:' ||
            config('database.connections.sqlite.url')
        ) {
            throw new \RuntimeException(
                'Tests require isolated SQLite memory.'
            );
        }

        $this->refreshIsolatedDatabase();
    }

    private function employee(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ], $attributes));
    }

    public function test_login(): void
    {
        $user = $this->employee();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'device_name' => 'Waiter Tablet',
        ])->assertOk()
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonStructure([
                'data' => ['user', 'access_token', 'token_type'],
            ]);

        $this->assertDatabaseHas('login_activities', [
            'user_id' => $user->id,
            'event' => 'login_successful',
        ]);
    }

    public function test_invalid_password(): void
    {
        $user = $this->employee();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'WrongPassword',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_suspended_user_cannot_login(): void
    {
        $user = $this->employee(['status' => 'suspended']);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertUnprocessable();
    }

    public function test_guest_cannot_view_profile(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_authenticated_profile(): void
    {
        $user = $this->employee();

        $this->withToken($user->createToken('Phone')->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonMissingPath('data.password');
    }

    public function test_logout(): void
    {
        $user = $this->employee();

        $token = $user->createToken('Phone');

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $token->accessToken->id,
        ]);
    }

    public function test_logout_all(): void
    {
        $user = $this->employee();

        $token = $user->createToken('Phone');
        $user->createToken('Tablet');

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/auth/logout-all')
            ->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_suspended_account_access(): void
    {
        $user = $this->employee();

        $token = $user->createToken('Phone')->plainTextToken;

        $user->forceFill(['status' => 'suspended'])->save();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden();
    }

    public function test_change_password(): void
    {
        $user = $this->employee();

        $token = $user->createToken('Phone')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => self::PASSWORD,
                'password' => 'NewPassword@2026!',
                'password_confirmation' => 'NewPassword@2026!',
            ])->assertOk();

        $this->assertTrue(
            Hash::check('NewPassword@2026!', $user->fresh()->password)
        );

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_wrong_current_password(): void
    {
        $user = $this->employee();

        $this->withToken($user->createToken('Phone')->plainTextToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'WrongPassword',
                'password' => 'NewPassword@2026!',
                'password_confirmation' => 'NewPassword@2026!',
            ])->assertUnprocessable();
    }

    public function test_forgot_password(): void
    {
        Notification::fake();

        $user = $this->employee();

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class
        );
    }

    public function test_reset_password(): void
    {
        $user = $this->employee();

        $user->createToken('Old Device');

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ResetPassword@2026!',
            'password_confirmation' => 'ResetPassword@2026!',
        ])->assertOk();

        $this->assertTrue(
            Hash::check('ResetPassword@2026!', $user->fresh()->password)
        );

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_invalid_reset_token(): void
    {
        $user = $this->employee();

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => 'invalid',
            'password' => 'ResetPassword@2026!',
            'password_confirmation' => 'ResetPassword@2026!',
        ])->assertUnprocessable();
    }

    public function test_list_devices(): void
    {
        $user = $this->employee();

        $token = $user->createToken('Phone');

        $user->createToken('Tablet');

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/sessions')
            ->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonMissingPath('data.data.0.token');
    }

    public function test_cannot_delete_another_users_session(): void
    {
        $user = $this->employee();
        $other = $this->employee();

        $token = $user->createToken('Phone');
        $otherToken = $other->createToken('Tablet');

        $this->withToken($token->plainTextToken)
            ->deleteJson(
                '/api/v1/auth/sessions/'.$otherToken->accessToken->id
            )->assertNotFound();

        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $otherToken->accessToken->id,
        ]);
    }

    public function test_mandatory_password_change(): void
    {
        $user = $this->employee([
            'must_change_password' => true,
        ]);

        $token = $user->createToken(
            'Phone',
            ['password:change']
        )->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/auth/sessions')
            ->assertForbidden();
    }

    public function test_login_rate_limiting(): void
    {
        $user = $this->employee();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'WrongPassword',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'WrongPassword',
        ])->assertStatus(429);
    }
}
