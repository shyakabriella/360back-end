<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Modules\CustomerSession\Services\ParticipantAccessRules;

class ServiceRequestAccessRules
{
    public function __construct(
        private ParticipantAccessRules $participants,
        private ServiceRequestStatusRules $statuses
    ) {}

    public function canCreate(
        CustomerSession $session,
        CustomerSessionParticipant $participant,
        string $type
    ): bool {
        if (! array_key_exists(
            $type,
            config('service_requests.types', [])
        )) {
            return false;
        }

        return $this->participants->canAccess(
            $participant,
            $session
        )
            && in_array(
                $session->status,
                config(
                    'service_requests.session_statuses.'.$type,
                    []
                ),
                true
            );
    }

    public function ownsRequest(
        CustomerSession $session,
        CustomerSessionParticipant $participant,
        CustomerServiceRequest $request
    ): bool {
        return $session->id !== null
            && $participant->id !== null
            && $request->id !== null
            && $this->participants->belongsToSession(
                $participant,
                $session
            )
            && (string) $request->customer_session_id
                === (string) $session->id
            && (string) $request->customer_session_participant_id
                === (string) $participant->id;
    }

    public function canView(
        CustomerSession $session,
        CustomerSessionParticipant $participant,
        CustomerServiceRequest $request
    ): bool {
        return $this->participants->canAccess(
            $participant,
            $session
        )
            && $this->ownsRequest(
                $session,
                $participant,
                $request
            );
    }

    public function canWithdraw(
        CustomerSession $session,
        CustomerSessionParticipant $participant,
        CustomerServiceRequest $request
    ): bool {
        return $this->canView(
            $session,
            $participant,
            $request
        )
            && $this->statuses->canCustomerWithdraw(
                $request->status
            );
    }
}
