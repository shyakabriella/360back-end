<?php

namespace App\Modules\Business\Services;

use App\Domain\HotelManagement\TenantManagement;
use App\Models\BusinessProfile;
use App\Models\Role;
use App\Models\User;
use App\Modules\Outlet\Services\OutletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessOnboardingService
{
    public function register(array $data, User $actor): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            $ownerEmail = Str::lower($data['owner_email']);

            if (User::query()->where('email', $ownerEmail)->exists()) {
                throw ValidationException::withMessages([
                    'owner_email' => 'This email already belongs to an account.',
                ]);
            }

            $organization = app(TenantManagement::class)
                ->registerOrganization($actor, [
                    'name' => $data['name'],
                    'type' => $data['structure'] === 'multiple_locations'
                        ? 'group' : 'independent',
                    'legal_name' => $data['legal_name'] ?? null,
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'country' => $data['country'],
                ]);

            $locationType = match ($data['business_type']) {
                'hotel', 'guest_house' => 'hotel',
                'resort' => 'resort',
                'bar', 'lounge' => 'bar',
                default => 'restaurant',
            };

            $location = app(TenantManagement::class)
                ->registerHotel($actor, $organization, [
                    'name' => $data['location_name'] ?? $data['name'],
                    'code' => 'LOC-'.strtoupper(Str::random(16)),
                    'business_type' => $locationType,
                    'country' => $data['country'],
                    'address' => $data['address'] ?? null,
                ]);

            $location->settings()->firstOrFail()->forceFill([
                'currency' => $data['currency'],
                'timezone' => $data['timezone'],
            ])->save();

            $outlet = null;

            $outletType = config(
                'irp_business.default_outlet_types.'
                .$data['business_type']
            );

            if ($outletType !== null) {
                $outlet = app(OutletService::class)->create(
                    $location,
                    [
                        'name' => 'Main Outlet',
                        'code' => 'OUT-'.strtoupper(
                            Str::random(16)
                        ),
                        'type' => $outletType,
                        'dine_in_enabled' => ! in_array(
                            $data['business_type'],
                            ['takeaway', 'catering'],
                            true
                        ),
                        'takeaway_enabled' => in_array(
                            $data['business_type'],
                            [
                                'restaurant',
                                'cafe',
                                'bakery',
                                'fast_food',
                                'takeaway',
                            ],
                            true
                        ),
                        'delivery_enabled' => false,
                        'qr_ordering_enabled' => false,
                    ]
                );
            }

            $profile = BusinessProfile::query()->create([
                'organization_id' => $organization->id,
                'display_name' => $data['name'],
                'business_type' => $data['business_type'],
                'structure' => $data['structure'],
                'legal_name' => $data['legal_name'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'country' => $data['country'],
                'currency' => $data['currency'],
                'timezone' => $data['timezone'],
            ]);

            $password = 'Irp@'.bin2hex(random_bytes(18)).'A1!';

            $owner = new User;

            $owner->forceFill([
                'name' => $data['owner_name'],
                'email' => $ownerEmail,
                'password' => Hash::make($password),
                'status' => 'active',
                'must_change_password' => true,
            ])->save();

            $profile->forceFill([
                'owner_user_id' => $owner->id,
                'enabled_modules' => app(
                    BusinessModuleAccess::class
                )->defaults($data['business_type']),
            ])->save();

            $organization->members()->forceCreate([
                'user_id' => $owner->id,
                'status' => 'active',
            ]);

            $location->members()->forceCreate([
                'organization_id' => $organization->id,
                'user_id' => $owner->id,
                'status' => 'active',
            ]);

            $role = Role::query()
                ->where('slug', 'hotel_owner')
                ->where('scope', 'organization')
                ->where('status', 'active')
                ->whereNull('hotel_id')
                ->firstOrFail();

            $role->assignments()->forceCreate([
                'user_id' => $owner->id,
                'organization_id' => $organization->id,
                'hotel_id' => null,
            ]);

            return [
                'business' => [
                    'id' => $profile->public_id,
                    'reference' => $profile->business_reference,
                    'name' => $profile->display_name,
                    'type' => $profile->business_type,
                    'onboarding_status' => 'pending',
                ],
                'location' => [
                    'id' => $location->public_id,
                    'name' => $location->name,
                ],
                'outlet' => $outlet ? [
                    'id' => $outlet->public_id,
                    'name' => $outlet->name,
                    'type' => $outlet->type,
                    'status' => $outlet->status,
                    'operational_status' => $outlet->operational_status,
                ] : null,
                'owner' => [
                    'name' => $owner->name,
                    'email' => $owner->email,
                    'must_change_password' => true,
                ],
                'temporary_password' => $password,
            ];
        });
    }
}
