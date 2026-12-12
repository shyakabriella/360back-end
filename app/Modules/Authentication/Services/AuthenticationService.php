<?php

namespace App\Modules\Authentication\Services;

use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthenticationService
{
    public function login(array $data, Request $request): array
    {
        $user = User::query()
            ->where('email', $data['email'])
            ->first();

        if (! $user) {
            // Perform hashing work even for unknown accounts.
            Hash::make($data['password']);

            $this->recordActivity(
                $request,
                null,
                'login_failed',
                false,
                'invalid_credentials'
            );

            $this->invalidCredentials();
        }

        if (! Hash::check($data['password'], $user->password)) {
            $this->recordActivity(
                $request,
                $user,
                'login_failed',
                false,
                'invalid_credentials'
            );

            $this->invalidCredentials();
        }

        if (! $user->isActive()) {
            $this->recordActivity(
                $request,
                $user,
                'login_failed',
                false,
                'account_unavailable'
            );

            $this->invalidCredentials();
        }

        return DB::transaction(function () use (
            $user,
            $data,
            $request
        ) {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (! $user->isActive() ||
                ! Hash::check($data['password'], $user->password)) {
                $this->invalidCredentials();
            }

            $user->forceFill([
                'last_login_at' => now(),
                'last_login_ip' => $request->ip(),
            ])->save();

            $token = $user->createToken(
                $data['device_name'] ?? 'Web Application',
                $user->must_change_password
                    ? ['password:change']
                    : ['*'],
                now()->addHours(12)
            );

            $this->recordActivity(
                $request,
                $user,
                'login_successful',
                true
            );

            return [
                'user' => $user->withAccessToken($token->accessToken),
                'token' => $token->plainTextToken,
                'expires_at' => $token->accessToken->expires_at,
            ];
        });
    }

    public function logout(Request $request): void
    {
        $user = $request->user();

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        $this->recordActivity(
            $request,
            $user,
            'logout',
            true
        );
    }

    public function logoutAll(Request $request): void
    {
        DB::transaction(function () use ($request) {
            $user = $request->user();

            $user->tokens()->delete();

            $this->recordActivity(
                $request,
                $user,
                'logout_all',
                true
            );
        });
    }

    private function invalidCredentials(): never
    {
        throw ValidationException::withMessages([
            'email' => [
                'The provided credentials are incorrect or the account is unavailable.',
            ],
        ]);
    }

    private function recordActivity(
        Request $request,
        ?User $user,
        string $event,
        bool $successful,
        ?string $reason = null
    ): void {
        LoginActivity::create([
            'user_id' => $user?->id,
            'email' => $user?->email ?? $request->input('email'),
            'event' => $event,
            'ip_address' => $request->ip(),
            'user_agent' => substr(
                $request->userAgent() ?? '',
                0,
                1000
            ),
            'device_name' => $request->input('device_name'),
            'successful' => $successful,
            'failure_reason' => $reason,
        ]);
    }
}
