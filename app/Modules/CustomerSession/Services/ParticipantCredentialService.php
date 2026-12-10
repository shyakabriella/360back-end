<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParticipantCredentialService
{
    public function __construct(
        private CustomerTokenService $tokens,
        private ParticipantAccessRules $access
    ) {}

    public function issueForAuthorizedJoin(
        CustomerSession $session,
        array $data,
        int $durationMinutes
    ): array {
        $data = Validator::make($data, [
            'display_name' => [
                'nullable', 'string', 'max:100',
            ],

            'device_name' => [
                'nullable', 'string', 'max:100',
            ],

            'participant_type' => [
                'required',
                Rule::in(['host', 'guest']),
            ],
        ])->validate();

        if ($durationMinutes < 1 || $durationMinutes > 1440) {
            throw ValidationException::withMessages([
                'duration' => 'Invalid customer token duration.',
            ]);
        }

        return DB::transaction(function () use (
            $session, $data, $durationMinutes
        ) {
            $session = CustomerSession::query()
                ->lockForUpdate()
                ->findOrFail($session->id);

            if (
                ! in_array(
                    $session->status,
                    ['pending', 'active'],
                    true
                ) ||
                $session->isPendingExpired()
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Session is not accepting participants.',
                ]);
            }

            $participantCount = $session->participants()
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->count();

            if (
                $participantCount >=
                config('customer_sessions.maximum_participants', 100)
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Participant limit reached.',
                ]);
            }

            if (
                $data['participant_type'] === 'host' &&
                $session->participants()
                    ->where('participant_type', 'host')
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'participant_type' => 'Session already has a host.',
                ]);
            }

            $token = $this->tokens->generate();

            $participant = new CustomerSessionParticipant;

            $participant->forceFill([
                'customer_session_id' => $session->id,
                'display_name' => $data['display_name'] ?? null,
                'device_name' => $data['device_name'] ?? null,
                'participant_type' => $data['participant_type'],
                'token_hash' => $this->tokens->hash($token),
                'status' => 'active',
                'joined_at' => now(),
                'last_activity_at' => now(),
                'expires_at' => now()->addMinutes($durationMinutes),
                'revoked_at' => null,
            ])->save();

            return [
                'participant' => $participant,
                'access_token' => $token,
            ];
        });
    }

    public function authenticate(
        string $token
    ): CustomerSessionParticipant {
        abort_unless(
            $this->tokens->isValidFormat($token),
            401
        );

        $participant = CustomerSessionParticipant::query()
            ->where('token_hash', $this->tokens->hash($token))
            ->with('customerSession')
            ->first();

        abort_unless(
            $participant &&
            $participant->customerSession,
            401
        );

        abort_unless(
            $this->access->canAccess(
                $participant,
                $participant->customerSession
            ),
            401
        );

        return $participant;
    }

    public function revoke(
        CustomerSessionParticipant $participant
    ): void {
        DB::transaction(function () use ($participant) {
            $session = CustomerSession::query()
                ->lockForUpdate()
                ->findOrFail(
                    $participant->customer_session_id
                );

            $participant = $session->participants()
                ->lockForUpdate()
                ->findOrFail($participant->id);

            if ($participant->revoked_at !== null) {
                return;
            }

            $participant->forceFill([
                'status' => 'revoked',
                'revoked_at' => now(),
            ])->save();
        });
    }
}
