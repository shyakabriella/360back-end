<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;

class ParticipantAccessRules
{
    public function belongsToSession(
        CustomerSessionParticipant $participant,
        CustomerSession $session
    ): bool {
        return $participant->customer_session_id !== null
            && $session->id !== null
            && (string) $participant->customer_session_id
                === (string) $session->id;
    }

    public function canAccess(
        CustomerSessionParticipant $participant,
        CustomerSession $session
    ): bool {
        return $this->belongsToSession(
            $participant,
            $session
        )
            && $participant->hasValidCredential()
            && ! $session->isTerminal()
            && ! $session->isPendingExpired()
            && in_array(
                $session->status,
                ['pending', 'active', 'payment_pending'],
                true
            );
    }

    public function canPlaceOrder(
        CustomerSessionParticipant $participant,
        CustomerSession $session
    ): bool {
        return $this->canAccess(
            $participant,
            $session
        )
            && $session->status === 'active';
    }

    public function canRequestPayment(
        CustomerSessionParticipant $participant,
        CustomerSession $session
    ): bool {
        return $this->canAccess(
            $participant,
            $session
        )
            && $session->isLive();
    }

    public function canAccessParticipantOrder(
        CustomerSessionParticipant $participant,
        CustomerSession $session,
        int $orderParticipantId
    ): bool {
        return $this->canAccess(
            $participant,
            $session
        )
            && $session->isLive()
            && $participant->id !== null
            && (int) $participant->id === $orderParticipantId;
    }
}
