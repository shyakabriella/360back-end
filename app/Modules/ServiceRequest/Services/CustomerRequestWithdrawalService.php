<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Modules\CustomerSession\Services\CustomerTokenService;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\ServiceRequest\Events\ServiceRequestCancelled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CustomerRequestWithdrawalService
{
    public function __construct(
        private SessionApprovalService $sessions,
        private ServiceRequestAccessRules $access,
        private CustomerTokenService $tokens,
        private HotelQrAccessVerifier $hotels
    ) {}

    public function withdraw(
        CustomerSession $session,
        CustomerSessionParticipant $participant,
        CustomerServiceRequest $request,
        string $accessToken,
        ?string $reason = null
    ): CustomerServiceRequest {
        Validator::make([
            'reason' => $reason,
        ], [
            'reason' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $hotel = $session->hotel;
        $outlet = $session->outlet;

        abort_unless($hotel && $outlet, 403);

        return DB::transaction(function () use (
            $hotel, $outlet, $session,
            $participant, $request,
            $accessToken, $reason
        ) {
            [$table, $session] = $this->sessions->lockContext(
                $hotel, $outlet, $session
            );

            $participant = $session->participants()
                ->lockForUpdate()
                ->findOrFail($participant->id);

            abort_unless(
                $participant->hasValidCredential() &&
                $this->tokens->matches(
                    $accessToken,
                    $participant->token_hash
                ),
                401
            );

            abort_unless(
                $this->hotels->allowsQrAccess($session->hotel),
                403
            );

            $request = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->where(
                    'customer_session_participant_id',
                    $participant->id
                )
                ->lockForUpdate()
                ->findOrFail($request->id);

            abort_unless(
                $this->access->canView(
                    $session, $participant, $request
                ),
                403
            );

            if ($request->status === 'cancelled') {
                return $request;
            }

            if (! $this->access->canWithdraw(
                $session, $participant, $request
            )) {
                throw ValidationException::withMessages([
                    'request' => 'Only pending requests can be withdrawn.',
                ]);
            }

            $reason = blank($reason)
                ? 'Withdrawn by customer'
                : trim($reason);

            $request->fillForHistory([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'closure_reason' => $reason,
            ]);

            ServiceRequestCancelled::record($request, [
                'customer_session_participant_id' => $participant->id,

                'actor_type' => 'customer',

                'event' => 'request_withdrawn',

                'previous_status' => 'pending',

                'new_status' => 'cancelled',

                'reason' => $reason,
            ]);

            return $request->fresh();
        });
    }
}
