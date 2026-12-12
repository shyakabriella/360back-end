<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\User;
use App\Modules\Authentication\Rules\AccountPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserAccountController
{
    public function __construct(
        private TenantAccess $access
    ) {}

    private function authorizeAccountManagement(
        Request $request
    ): void {
        $actor = $request->user();

        abort_unless(
            $actor instanceof User
            && $actor->isActive()
            && ! $actor->must_change_password
            && $actor->tokenCan('*'),
            403
        );

        // Global account management is restricted to
        // active canonical platform Super Administrators.
        $administrator = DB::table('user_roles')
            ->join(
                'roles',
                'roles.id',
                '=',
                'user_roles.role_id'
            )
            ->where('user_roles.user_id', $actor->getKey())
            ->where('roles.slug', 'super_admin')
            ->where('roles.scope', 'platform')
            ->where('roles.status', 'active')
            ->whereNull('roles.hotel_id')
            ->whereNull('user_roles.organization_id')
            ->whereNull('user_roles.hotel_id')
            ->exists();

        abort_unless(
            $administrator
            && $this->access->platform(
                $actor,
                'organizations.members.assign'
            ),
            403
        );
    }

    private function account(User $user): array
    {
        return [
            'id' => $user->getKey(),
            'is_platform_account' => $this->isPlatformAccount($user),

            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'must_change_password' => (bool) $user->must_change_password,
            'email_verified_at' => $user->email_verified_at,
            'last_login_at' => $user->last_login_at,
            'created_at' => $user->created_at,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAccountManagement($request);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => [
                'nullable',
                Rule::in(['active', 'suspended']),
            ],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $query = User::query();

        if (! empty($filters['search'])) {
            $search = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $filters['search']
            );

            $query->where(function ($query) use ($search): void {
                $query->whereRaw(
                    "name LIKE ? ESCAPE '!'",
                    ["%{$search}%"]
                )->orWhereRaw(
                    "email LIKE ? ESCAPE '!'",
                    ["%{$search}%"]
                );
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $users = $query
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $users->getCollection()
                ->map(fn (User $user) => $this->account($user))
                ->values(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(
        Request $request,
        string $user
    ): JsonResponse {
        $this->authorizeAccountManagement($request);

        $account = User::query()->findOrFail($user);

        return response()->json([
            'data' => $this->account($account),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAccountManagement($request);

        $request->merge([
            'name' => is_string($request->input('name'))
                ? trim($request->input('name'))
                : $request->input('name'),
            'email' => is_string($request->input('email'))
                ? strtolower(trim($request->input('email')))
                : $request->input('email'),
        ]);

        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                ...AccountPassword::rules(),
                'confirmed',
            ],

            // Memberships and privileges must be
            // assigned through the existing RBAC endpoints.
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
            'role_id' => ['prohibited'],
            'permissions' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'hotel_id' => ['prohibited'],
            'status' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'must_change_password' => ['prohibited'],
        ]);

        if (
            User::query()
                ->whereRaw('LOWER(email) = ?', [$attributes['email']])
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'email' => 'This email address is already registered.',
            ]);
        }

        try {
            $account = DB::transaction(
                function () use ($request, $attributes): User {
                    $this->authorizeAccountManagement($request);

                    $user = new User;

                    $user->forceFill([
                        'name' => trim($attributes['name']),
                        'email' => $attributes['email'],
                        'password' => Hash::make($attributes['password']),
                        'status' => 'active',
                        'must_change_password' => true,
                        'email_verified_at' => null,
                    ])->save();

                    ModuleOneAudit::record(
                        $request->user(),
                        'user.account.created',
                        (string) $user->getKey()
                    );

                    return $user->refresh();
                },
                3
            );

        } catch (UniqueConstraintViolationException $exception) {
            if (! User::query()->whereRaw(
                'LOWER(email) = ?',
                [$attributes['email']]
            )->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => 'This email address is already registered.',
            ]);
        }

        return response()->json([
            'message' => 'User account created.',
            'data' => $this->account($account),
        ], 201)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Platform accounts must not be modified through ordinary
     * user management operations.
     */
    private function isPlatformAccount(User $user): bool
    {
        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->getKey())
            ->where('roles.scope', 'platform')
            ->exists();
    }

    private function ensureManageable(
        Request $request,
        User $account
    ): void {
        abort_if(
            (int) $request->user()->getKey() ===
                (int) $account->getKey(),
            403,
            'You cannot modify your own account here.'
        );

        abort_if(
            $this->isPlatformAccount($account),
            403,
            'Platform administrator accounts are protected.'
        );
    }

    /**
     * Update ordinary account profile information.
     *
     * Email changes are intentionally excluded because
     * email is an authentication and recovery identifier.
     */
    public function update(
        Request $request,
        string $user
    ): JsonResponse {
        $this->authorizeAccountManagement($request);

        $request->merge([
            'name' => is_string($request->input('name'))
                ? trim($request->input('name'))
                : $request->input('name'),
        ]);

        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['prohibited'],
            'password' => ['prohibited'],
            'status' => ['prohibited'],
            'roles' => ['prohibited'],
            'permissions' => ['prohibited'],
            'hotel_id' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'must_change_password' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
        ]);

        $account = DB::transaction(
            function () use ($request, $user, $attributes): User {
                $this->authorizeAccountManagement($request);

                $account = User::query()
                    ->lockForUpdate()
                    ->findOrFail($user);

                $this->ensureManageable($request, $account);

                $account->forceFill([
                    'name' => $attributes['name'],
                ])->save();

                ModuleOneAudit::record(
                    $request->user(),
                    'user.account.updated',
                    (string) $account->getKey()
                );

                return $account->refresh();
            },
            3
        );

        return response()->json([
            'message' => 'User account updated.',
            'data' => $this->account($account),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Suspend an ordinary account and immediately revoke
     * all authentication tokens and password reset requests.
     */
    public function suspend(
        Request $request,
        string $user
    ): JsonResponse {
        $this->authorizeAccountManagement($request);

        $account = DB::transaction(
            function () use ($request, $user): User {
                $this->authorizeAccountManagement($request);

                $account = User::query()
                    ->lockForUpdate()
                    ->findOrFail($user);

                $this->ensureManageable($request, $account);

                $account->forceFill([
                    'status' => 'suspended',
                    'remember_token' => null,
                ])->save();

                $account->tokens()->delete();

                DB::table('password_reset_tokens')
                    ->where('email', $account->email)
                    ->delete();

                ModuleOneAudit::record(
                    $request->user(),
                    'user.account.suspended',
                    (string) $account->getKey()
                );

                return $account->refresh();
            },
            3
        );

        return response()->json([
            'message' => 'User account suspended. All sessions revoked.',
            'data' => $this->account($account),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Reactivate an ordinary account.
     *
     * Previously revoked sessions are not restored.
     * Existing memberships and role grants remain intact.
     */
    public function activate(
        Request $request,
        string $user
    ): JsonResponse {
        $this->authorizeAccountManagement($request);

        $account = DB::transaction(
            function () use ($request, $user): User {
                $this->authorizeAccountManagement($request);

                $account = User::query()
                    ->lockForUpdate()
                    ->findOrFail($user);

                $this->ensureManageable($request, $account);

                abort_unless(
                    $account->status === 'suspended',
                    409,
                    'Only suspended accounts can be reactivated.'
                );

                $account->forceFill([
                    'status' => 'active',
                ])->save();

                ModuleOneAudit::record(
                    $request->user(),
                    'user.account.activated',
                    (string) $account->getKey()
                );

                return $account->refresh();
            },
            3
        );

        return response()->json([
            'message' => 'User account activated.',
            'data' => $this->account($account),
        ])->header('Cache-Control', 'private, no-store');
    }
}
