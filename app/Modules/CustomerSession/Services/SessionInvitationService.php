<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSession;
use App\Models\CustomerSessionInvitation;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SessionInvitationService
{
    public function __construct(
        private InvitationTokenService $tokens,
        private SessionApprovalService $approval,
        private ParticipantCredentialService $credentials,
        private HotelQrAccessVerifier $hotels,
        private HotelSettingsService $settings
    ) {}

    public function issue(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        User $actor
    ): array {
        return DB::transaction(function () use (
            $hotel, $outlet, $session, $actor
        ) {
            [$table, $session] = $this->approval->lockContext(
                $hotel, $outlet, $session
            );

            $this->ensureJoinAllowed($session);

            $participants = $session->participants()
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->count();

            $outstanding = CustomerSessionInvitation::query()
                ->where('customer_session_id', $session->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->count();

            if (
                $participants + $outstanding >=
                min($session->guest_count, $table->capacity)
            ) {
                throw ValidationException::withMessages([
                    'session' => 'No additional guest spaces available.',
                ]);
            }

            $token = $this->tokens->generate();

            $invitation = new CustomerSessionInvitation;

            $invitation->forceFill([
                'customer_session_id' => $session->id,
                'created_by' => $actor->id,
                'token_hash' => $this->tokens->hash($token),
                'expires_at' => now()->addMinutes(5),
            ])->save();

            $session->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'guest_invitation_created',
            ]);

            return [
                'public_id' => $invitation->public_id,
                'invitation_token' => $token,
                'expires_at' => $invitation->expires_at,
            ];
        });
    }

    public function redeem(array $data): array
    {
        $data = Validator::make($data, [
            'invitation_token' => [
                'required',
                'string',
                'regex:/\Acsi_[a-f0-9]{64}\z/',
            ],
            'display_name' => [
                'nullable', 'string', 'max:100',
            ],
            'device_name' => [
                'nullable', 'string', 'max:100',
            ],
        ])->validate();

        $hash = $this->tokens->hash(
            $data['invitation_token']
        );

        $candidate = CustomerSessionInvitation::query()
            ->where('token_hash', $hash)
            ->first();

        abort_unless($candidate, 404);

        $session = $candidate->customerSession;

        abort_unless($session, 404);

        $hotel = $session->hotel;
        $outlet = $session->outlet;

        abort_unless($hotel && $outlet, 404);

        return DB::transaction(function () use (
            $hotel, $outlet, $session, $hash, $data
        ) {
            [$table, $session] = $this->approval->lockContext(
                $hotel, $outlet, $session
            );

            $invitation = CustomerSessionInvitation::query()
                ->where('customer_session_id', $session->id)
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $invitation && $invitation->isUsable(),
                404
            );

            $this->ensureJoinAllowed($session);

            $participants = $session->participants()
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->count();

            if (
                $participants >=
                min($session->guest_count, $table->capacity)
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Guest limit reached.',
                ]);
            }

            $duration = (int) $this->settings->get(
                $hotel,
                'restaurant.customer_session_minutes'
            );

            $result = $this->credentials
                ->issueForAuthorizedJoin(
                    $session,
                    [
                        'participant_type' => 'guest',
                        'display_name' => $data['display_name'] ?? null,
                        'device_name' => $data['device_name'] ?? null,
                    ],
                    $duration
                );

            $invitation->forceFill([
                'used_at' => now(),
            ])->save();

            $session->histories()->create([
                'actor_type' => 'customer',
                'event' => 'guest_joined',
            ]);

            return [
                'session' => $session->fresh(),
                'participant' => $result['participant'],
                'access_token' => $result['access_token'],
            ];
        });
    }

    private function ensureJoinAllowed(
        CustomerSession $session
    ): void {
        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $table = $session->outletTable;

        abort_unless(
            $hotel &&
            $outlet &&
            $table &&
            $this->hotels->allowsQrAccess($hotel),
            403
        );

        if (
            $session->status !== 'active' ||
            ! $outlet->isActive() ||
            ! $table->isActive() ||
            $table->service_status !== 'occupied'
        ) {
            throw ValidationException::withMessages([
                'session' => 'Session is not accepting guests.',
            ]);
        }
    }
}
