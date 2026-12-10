<?php

namespace App\Modules\ServiceRequest\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerServiceRequest;
use App\Modules\ServiceRequest\Resources\CustomerServiceRequestResource;
use App\Modules\ServiceRequest\Services\CustomerRequestWithdrawalService;
use App\Modules\ServiceRequest\Services\CustomerServiceRequestService;
use App\Modules\ServiceRequest\Services\ServiceRequestAccessRules;
use Illuminate\Http\Request;

class CustomerRequestController extends Controller
{
    public function index(Request $request)
    {
        [$session, $participant] = $this->context($request);

        $requests = CustomerServiceRequest::query()
            ->where('customer_session_id', $session->id)
            ->where(
                'customer_session_participant_id',
                $participant->id
            )
            ->latest('id')
            ->paginate(20);

        return CustomerServiceRequestResource::collection(
            $requests
        )->response()->header(
            'Cache-Control',
            'private, no-store'
        );
    }

    public function store(
        Request $request,
        CustomerServiceRequestService $service
    ) {
        [$session, $participant] = $this->context($request);

        $result = $service->create(
            $session,
            $participant,
            $request->bearerToken(),
            $request->all()
        );

        return response()->json([
            'success' => true,
            'created' => $result['created'],
            'data' => new CustomerServiceRequestResource(
                $result['request']
            ),
        ], $result['created'] ? 201 : 200)
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function show(
        Request $request,
        string $serviceRequest,
        ServiceRequestAccessRules $access
    ) {
        [$session, $participant] = $this->context($request);

        $record = $this->findRequest(
            $session->id,
            $participant->id,
            $serviceRequest
        );

        abort_unless(
            $access->canView(
                $session, $participant, $record
            ),
            403
        );

        return (new CustomerServiceRequestResource($record))
            ->response()
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function withdraw(
        Request $request,
        string $serviceRequest,
        CustomerRequestWithdrawalService $service
    ) {
        [$session, $participant] = $this->context($request);

        $record = $this->findRequest(
            $session->id,
            $participant->id,
            $serviceRequest
        );

        $data = $request->validate([
            'reason' => [
                'nullable', 'string', 'max:1000',
            ],
        ]);

        $result = $service->withdraw(
            $session,
            $participant,
            $record,
            $request->bearerToken(),
            $data['reason'] ?? null
        );

        return (new CustomerServiceRequestResource($result))
            ->response()
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    private function context(Request $request): array
    {
        $session = $request->attributes->get(
            'customer_session'
        );

        $participant = $request->attributes->get(
            'customer_participant'
        );

        abort_unless(
            $session &&
            $participant &&
            is_string($request->bearerToken()),
            401
        );

        return [$session, $participant];
    }

    private function findRequest(
        int $sessionId,
        int $participantId,
        string $publicId
    ): CustomerServiceRequest {
        return CustomerServiceRequest::query()
            ->where('customer_session_id', $sessionId)
            ->where(
                'customer_session_participant_id',
                $participantId
            )
            ->where('public_id', $publicId)
            ->firstOrFail();
    }
}
