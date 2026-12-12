<?php

namespace App\Modules\Business\Services;

use App\Models\BusinessProfile;
use App\Models\User;
use App\Modules\Business\Notifications\BusinessWelcomeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class BusinessInvitationService
{
    public function send(array $registration): string
    {
        $business = BusinessProfile::query()
            ->where(
                'public_id',
                $registration['business']['id']
            )->firstOrFail();

        return $this->sendForBusiness($business);
    }

    public function sendForBusiness(
        BusinessProfile $business
    ): string {
        $owner = User::query()
            ->find($business->owner_user_id);

        if (
            ! $owner ||
            ! $owner->isActive() ||
            ! $owner->must_change_password
        ) {
            return 'unavailable';
        }

        $validOwner = DB::table('user_roles as grants')
            ->join('roles', 'roles.id', '=', 'grants.role_id')
            ->join(
                'organization_memberships as members',
                function ($join) {
                    $join->on(
                        'members.organization_id',
                        '=',
                        'grants.organization_id'
                    )->on(
                        'members.user_id',
                        '=',
                        'grants.user_id'
                    );
                }
            )
            ->where('grants.user_id', $owner->id)
            ->where('grants.organization_id', $business->organization_id)
            ->whereNull('grants.hotel_id')
            ->where('roles.slug', 'hotel_owner')
            ->where('roles.scope', 'organization')
            ->where('roles.status', 'active')
            ->where('members.status', 'active')
            ->exists();

        if (! $validOwner) {
            return 'unavailable';
        }

        if (
            ! $business->organization()
                ->where('status', 'active')
                ->exists()
        ) {
            return 'unavailable';
        }

        $claimed = DB::transaction(function () use ($business) {
            $locked = BusinessProfile::query()
                ->lockForUpdate()
                ->findOrFail($business->id);

            if (
                $locked->invitation_last_attempt_at &&
                $locked->invitation_last_attempt_at
                    ->greaterThan(now()->subMinute())
            ) {
                return false;
            }

            $locked->forceFill([
                'invitation_status' => 'sending',
                'invitation_attempts' => $locked->invitation_attempts + 1,
                'invitation_last_attempt_at' => now(),
            ])->save();

            return true;
        });

        if (! $claimed) {
            return 'throttled';
        }

        $status = 'failed';

        if (
            app()->environment('local') &&
            config('mail.default') !== 'array'
        ) {
            $status = 'local_delivery_disabled';
        } else {
            try {
                $result = Password::broker()->sendResetLink(
                    [
                        'email' => $owner->email,
                        'status' => 'active',
                    ],
                    function (User $user, string $token) use ($business) {
                        $user->notify(
                            new BusinessWelcomeNotification(
                                $token,
                                $business->display_name,
                                $business->business_reference
                            )
                        );
                    }
                );

                $status = match ($result) {
                    Password::RESET_LINK_SENT => 'sent',
                    Password::RESET_THROTTLED => 'throttled',
                    default => 'failed',
                };
            } catch (\Throwable $exception) {
                $status = 'failed';
            }
        }

        $attributes = [
            'invitation_status' => $status,
        ];

        if ($status === 'sent') {
            $attributes['invitation_sent_at'] = now();
        }

        $business->forceFill($attributes)->save();

        return $status;
    }
}
