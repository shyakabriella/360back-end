<?php

namespace Database\Seeders;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\Role;
use App\Models\User;
use App\Modules\Authentication\Rules\AccountPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use SensitiveParameter;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        DatabaseSeeder::requireHotelManagement();

        $local = app()->environment('local', 'testing');
        $name = config('irp_admin.name') ?? ($local ? 'ASHBHUB Administrator' : null);
        $email = config('irp_admin.email') ?? ($local ? 'admin@ashbhub.com' : null);
        $name = is_string($name) ? trim($name) : null;
        $email = is_string($email) ? mb_strtolower(trim($email)) : null;

        if (Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ])->fails()) {
            throw new RuntimeException('Configure a valid IRP_ADMIN_NAME and IRP_ADMIN_EMAIL.');
        }

        if (! $local && $email === 'admin@ashbhub.com') {
            throw new RuntimeException('Configure a non-development administrator email outside local and testing environments.');
        }

        $existing = $this->existingAdministrator($email);
        $passwordHash = $existing === null ? Hash::make($this->password()) : null;

        $created = DB::transaction(function () use ($name, $email, $passwordHash): bool {
            $role = $this->platformRole()->lockForUpdate()->firstOrFail();
            $this->verifyPlatformPermissions($role);

            $existing = $this->existingAdministrator($email, lock: true);
            if ($existing !== null) {
                return false;
            }

            if ($passwordHash === null) {
                throw new RuntimeException('Administrator account changed during seeding. Rerun the seeder.');
            }

            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $passwordHash,
                'status' => 'active',
                'email_verified_at' => now(),
                'must_change_password' => false,
                'password_changed_at' => now(),
            ]);

            if (! $user->save()) {
                throw new RuntimeException('Administrator creation was rejected.');
            }

            $grant = $role->assignments()->forceCreate(['user_id' => $user->getKey()]);
            if (! $grant->exists) {
                throw new RuntimeException('Super Admin assignment was rejected.');
            }

            $this->verifyAdministrator($user, $role);
            ModuleOneAudit::record($user, 'platform.admin.provisioned');

            return true;
        }, 3);

        $this->command?->info($created ? 'Platform administrator created.' : 'Existing platform administrator verified.');
    }

    /** @return Builder<Role> */
    private function platformRole(): Builder
    {
        return Role::query()->where('slug', 'super_admin')->where('scope', 'platform')
            ->where('status', 'active')->whereNull('hotel_id');
    }

    private function existingAdministrator(string $email, bool $lock = false): ?User
    {
        $query = User::query()->whereRaw('LOWER(email) = ?', [$email])->limit(2);
        if ($lock) {
            $query->lockForUpdate();
        }

        $matches = $query->get();
        if ($matches->isEmpty()) {
            return null;
        }

        if ($matches->count() !== 1) {
            throw new RuntimeException('Administrator email matches multiple accounts. Resolve the collision before seeding.');
        }

        $user = $matches->sole();
        $this->verifyAdministrator($user, $this->platformRole()->firstOrFail());

        return $user;
    }

    private function verifyAdministrator(User $user, Role $role): void
    {
        if (! $role->assignments()->where('user_id', $user->getKey())
            ->whereNull('organization_id')->whereNull('hotel_id')->exists()) {
            throw new RuntimeException('Administrator email belongs to an existing account without a platform Super Admin grant. Promotion requires separate explicit authorization.');
        }

        if (! $user->isActive() || $user->email_verified_at === null || $user->must_change_password) {
            throw new RuntimeException('Existing Super Admin must have an active and verified account without a pending password change.');
        }
    }

    private function verifyPlatformPermissions(Role $role): void
    {
        $required = array_keys(PermissionSeeder::baselineDefinitions());
        if ($role->permissions()->whereIn('permissions.slug', $required)->count() !== count($required)) {
            throw new RuntimeException('Run RolePermissionSeeder before provisioning the platform administrator.');
        }
    }

    private function password(): string
    {
        $password = config('irp_admin.password');

        if (($password === null || $password === '') && $this->command?->option('no-interaction') === false) {
            $password = $this->command->secret('Initial platform administrator password', false);
        }

        $password = $this->validatePassword($password);

        if (! app()->environment('local', 'testing') && strlen($password) < 20) {
            throw new RuntimeException('Administrator passwords outside local and testing environments require at least 20 bytes.');
        }

        return $password;
    }

    private function validatePassword(#[SensitiveParameter] mixed $password): string
    {
        if ($password === null || $password === '') {
            throw new RuntimeException('IRP_ADMIN_PASSWORD is required for non-interactive administrator creation.');
        }

        if (Validator::make(['password' => $password], ['password' => AccountPassword::rules()])->fails()) {
            throw new RuntimeException('Administrator password must be 12–64 characters and at most 72 bytes, with uppercase and lowercase letters, a number, and a symbol.');
        }

        return $password;
    }
}
