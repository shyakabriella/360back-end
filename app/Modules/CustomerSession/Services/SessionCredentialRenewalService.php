<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSessionParticipant;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionCredentialRenewalService
{
    public function __construct(
        private CustomerTokenService $tokens,
        private ParticipantAccessRules $access,
        private SessionApprovalService $approval,
        private HotelSettingsService $settings,
        private HotelQrAccessVerifier $hotels
    ) {}

    public function renew(
        CustomerSessionParticipant $participant,
        string $currentToken
    ): array {
        $session = $participant->customerSession;

        abort_unless($session, 401);

        $hotel = $session->hotel;
        $outlet = $session->outlet;

        abort_unless($hotel && $outlet, 401);

        return DB::transaction(function () use (
            $hotel, $outlet, $session,
            $participant, $currentToken
        ) {
            [$table, $session] = $this->approval->lockContext(
                $hotel, $outlet, $session
            );

            $participant = $session->participants()
                ->lockForUpdate()
                ->findOrFail($participant->id);

            abort_unless(
                $this->access->canAccess(
                    $participant, $session
                ) &&
                $this->tokens->matches(
                    $currentToken,
                    $participant->token_hash
                ),
                401
            );

            abort_unless(
                $this->hotels->allowsQrAccess(
                    $session->hotel
                ),
                403
            );

            if (! $session->isLive()) {
                throw ValidationException::withMessages([
                    'session' => 'Only live session credentials can be renewed.',
                ]);
            }

            $duration = (int) $this->settings->get(
                $hotel,
                'restaurant.customer_session_minutes'
            );

            if ($duration < 1 || $duration > 1440) {
                throw ValidationException::withMessages([
                    'duration' => 'Invalid session duration.',
                ]);
            }

            $token = $this->tokens->generate();

            $participant->forceFill([
                'token_hash' => $this->tokens->hash($token),
                'expires_at' => now()->addMinutes($duration),
                'last_activity_at' => now(),
            ])->save();

            $session->histories()->create([
                'actor_type' => 'customer',
                'event' => 'credential_renewed',
            ]);

            return [
                'access_token' => $token,
                'expires_at' => $participant->expires_at,
                'token_type' => 'Bearer',
            ];
        });
    }
}
