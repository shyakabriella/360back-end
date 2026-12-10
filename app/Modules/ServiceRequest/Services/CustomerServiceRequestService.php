<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Modules\CustomerSession\Services\CustomerTokenService;
use App\Modules\ServiceRequest\Events\ServiceRequestCreated;
use App\Modules\Settings\Services\HotelSettingsService;
use App\Modules\Table\Services\TableLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerServiceRequestService
{
    public function __construct(
        private ServiceRequestInputService $input,
        private ServiceRequestAccessRules $access,
        private ServiceRequestEligibilityService $eligibility,
        private CustomerTokenService $tokens,
        private TableLifecycleService $tables,
        private HotelSettingsService $settings
    ) {}

    public function create(
        CustomerSession $session,
        CustomerSessionParticipant $participant,
        string $accessToken,
        array $data
    ): array {
        $data = $this->input->validate($data);

        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $table = $session->outletTable;

        abort_unless(
            $hotel && $outlet && $table,
            403
        );

        return DB::transaction(function () use (
            $hotel, $outlet, $table,
            $session, $participant,
            $accessToken, $data
        ) {
            $table = $this->tables->lockTable(
                $hotel,
                $outlet,
                $table
            );

            $session = CustomerSession::query()
                ->forHotel($hotel->id)
                ->forOutlet($outlet->id)
                ->where('outlet_table_id', $table->id)
                ->lockForUpdate()
                ->findOrFail($session->id);

            $participant = $session->participants()
                ->lockForUpdate()
                ->findOrFail($participant->id);

            abort_unless(
                $this->tokens->matches(
                    $accessToken,
                    $participant->token_hash
                ) &&
                $participant->hasValidCredential() &&
                ! $session->isTerminal() &&
                ! $session->isPendingExpired(),
                401
            );

            $existing = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->where(
                    'customer_session_participant_id',
                    $participant->id
                )
                ->where(
                    'idempotency_key',
                    $data['idempotency_key']
                )
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $this->eligibility->ensureContext($session);
                abort_unless($this->access->canView($session, $participant, $existing), 401);

                if (
                    $existing->request_type !==
                        $data['request_type'] ||
                    $existing->customer_note !==
                        $data['customer_note']
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This key belongs to a different request.',
                    ]);
                }

                return [
                    'request' => $existing,
                    'created' => false,
                ];
            }

            abort_unless(
                $this->access->canCreate(
                    $session,
                    $participant,
                    $data['request_type']
                ),
                403
            );

            $this->eligibility->ensureAllowed($session, $data['request_type']);

            $active = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->where(
                    'customer_session_participant_id',
                    $participant->id
                )
                ->active()
                ->where(
                    'request_type',
                    $data['request_type']
                )
                ->first();

            if ($active) {
                throw ValidationException::withMessages([
                    'request_type' => 'You already have an unresolved request of this type.',
                ]);
            }

            $openCount = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->where(
                    'customer_session_participant_id',
                    $participant->id
                )
                ->active()
                ->count();

            if (
                $openCount >= config(
                    'service_requests.maximum_open_requests_per_participant',
                    4
                )
            ) {
                throw ValidationException::withMessages([
                    'request_type' => 'Maximum unresolved requests reached.',
                ]);
            }

            $responseSeconds = (int) $this->settings->get(
                $hotel,
                'restaurant.waiter_response_seconds'
            );

            if (
                $responseSeconds < 1 ||
                $responseSeconds > 3600
            ) {
                throw ValidationException::withMessages([
                    'response_time' => 'Invalid hotel response-time configuration.',
                ]);
            }

            $requestedAt = now();

            $request = new CustomerServiceRequest;

            $request->fillForHistory([
                'customer_session_id' => $session->id,

                'customer_session_participant_id' => $participant->id,

                'request_type' => $data['request_type'],

                'idempotency_key' => $data['idempotency_key'],

                'customer_note' => $data['customer_note'],

                'status' => 'pending',

                'priority' => 'normal',

                'requested_at' => $requestedAt,

                'response_due_at' => $requestedAt
                    ->copy()
                    ->addSeconds($responseSeconds),
            ]);

            ServiceRequestCreated::record($request, [
                'customer_session_participant_id' => $participant->id,

                'actor_type' => 'customer',

                'event' => 'request_created',

                'new_status' => 'pending',
            ]);

            $participant->forceFill([
                'last_activity_at' => now(),
            ])->save();

            $session->forceFill([
                'last_activity_at' => now(),
            ])->save();

            return [
                'request' => $request->fresh(),
                'created' => true,
            ];
        });
    }
}
