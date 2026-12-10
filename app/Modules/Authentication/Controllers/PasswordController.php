<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Models\LoginActivity;
use App\Models\User;
use App\Modules\Authentication\Notifications\ResetPasswordNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    private function passwordRules(): array
    {
        return [
            'required',
            'string',
            'confirmed',
            'max:64',
            PasswordRule::min(12)
                ->mixedCase()
                ->numbers()
                ->symbols(),
            function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password exceeds 72 bytes.');
                }
            },
        ];
    }

    public function change(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        DB::transaction(function () use ($request, $data) {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($request->user()->id);

            abort_unless($user->isActive(), 403);

            if (! Hash::check(
                $data['current_password'],
                $user->password
            )) {
                throw ValidationException::withMessages([
                    'current_password' => 'Incorrect current password.',
                ]);
            }

            $this->updatePassword(
                $user,
                $data['password'],
                $request,
                'password_changed'
            );

            Password::broker()->deleteToken($user);
        });

        return response()->json([
            'success' => true,
            'message' => 'Password changed. Please log in again.',
        ]);
    }

    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($data['email']));

        Password::sendResetLink(
            [
                'email' => $email,
                'status' => 'active',
            ],
            function (User $user, string $token) {
                $user->notify(
                    new ResetPasswordNotification($token)
                );
            }
        );

        return response()->json([
            'success' => true,
            'message' => 'If eligible, a password reset link will be sent.',
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        $data['email'] = strtolower(trim($data['email']));

        $status = DB::transaction(function () use ($data, $request) {
            $user = User::query()
                ->where('email', $data['email'])
                ->lockForUpdate()
                ->first();

            if (! $user || ! $user->isActive()) {
                return Password::INVALID_USER;
            }

            return Password::reset(
                $data,
                function (User $user, string $password) use ($request) {
                    $this->updatePassword(
                        $user,
                        $password,
                        $request,
                        'password_reset'
                    );
                }
            );
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Invalid or expired password reset request.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully. Please log in.',
        ]);
    }

    private function updatePassword(
        User $user,
        string $password,
        Request $request,
        string $event
    ): void {
        if (Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Choose a different password.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($password),
            'password_changed_at' => now(),
            'must_change_password' => false,
        ]);

        $user->setRememberToken(Str::random(60));
        $user->save();

        $user->tokens()->delete();

        LoginActivity::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'event' => $event,
            'ip_address' => $request->ip(),
            'successful' => true,
        ]);
    }
}
