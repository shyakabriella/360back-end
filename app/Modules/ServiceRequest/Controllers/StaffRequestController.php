<?php

namespace App\Modules\ServiceRequest\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerServiceRequest;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Modules\ServiceRequest\Policies\ServiceRequestAuthorization;
use App\Modules\ServiceRequest\Resources\StaffServiceRequestResource;
use App\Modules\ServiceRequest\Services\ServiceRequestEscalationService;
use App\Modules\ServiceRequest\Services\ServiceRequestLifecycleService;
use App\Modules\ServiceRequest\Services\ServiceRequestPriorityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffRequestController extends Controller
{
    public function __construct(
        private ServiceRequestAuthorization $authorization
    ) {}

    public function index(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $data = $request->validate([
            'status' => [
                'nullable',
                Rule::in(config('service_requests.statuses')),
            ],
            'request_type' => [
                'nullable',
                Rule::in(
                    array_keys(config('service_requests.types'))
                ),
            ],
            'priority' => [
                'nullable',
                Rule::in(config('service_requests.priorities')),
            ],
            'table' => ['nullable', 'ulid'],
            'per_page' => [
                'nullable', 'integer', 'min:1', 'max:100',
            ],
        ]);

        $query = $this->authorization->visibleQuery(
            $request->user(),
            $hotel,
            $outlet
        );

        foreach ([
            'status',
            'request_type',
            'priority',
        ] as $field) {
            if (! empty($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }

        if (isset($data['table'])) {
            $query->whereHas('customerSession.outletTable', fn ($table) => $table->where('public_id', $data['table']));
        }

        $records = $query
            ->with([
                'customerSession.outletTable',
                'participant',
                'acknowledgedBy',
            ])
            ->orderByRaw(
                "CASE priority
                    WHEN 'urgent' THEN 1
                    WHEN 'high' THEN 2
                    ELSE 3 END"
            )
            ->orderBy('requested_at')
            ->orderBy('id')
            ->paginate($data['per_page'] ?? 30);

        return StaffServiceRequestResource::collection(
            $records
        );
    }

    public function show(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $serviceRequest
    ) {
        $this->authorization->authorize(
            $request->user(),
            $hotel,
            $outlet,
            'service-requests.view',
            $serviceRequest
        );

        return $this->resource($serviceRequest);
    }

    public function transition(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $serviceRequest,
        ServiceRequestLifecycleService $service
    ) {
        $data = $request->validate([
            'status' => [
                'required',
                'in:acknowledged,in_progress,completed,cancelled,rejected',
            ],
            'reason' => [
                'nullable', 'string', 'max:1000',
            ],
        ]);

        $permission = match ($data['status']) {
            'acknowledged' => 'service-requests.acknowledge',
            'in_progress' => 'service-requests.start',
            'completed' => 'service-requests.complete',
            'cancelled' => 'service-requests.cancel',
            'rejected' => 'service-requests.reject',
        };

        $this->authorization->authorize(
            $request->user(),
            $hotel,
            $outlet,
            $permission,
            $serviceRequest
        );

        $record = DB::transaction(function () use (
            $request, $hotel, $outlet,
            $serviceRequest, $service,
            $permission, $data
        ) {
            $record = $service->lockRequest(
                $hotel, $outlet, $serviceRequest
            );

            $this->authorization->authorize(
                $request->user()->fresh() ?? abort(403),
                $hotel,
                $outlet,
                $permission,
                $record
            );

            return $service->transition(
                $hotel,
                $outlet,
                $record,
                $request->user(),
                $data['status'],
                $data['reason'] ?? null
            );
        });

        return $this->resource($record);
    }

    public function priority(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $serviceRequest,
        ServiceRequestPriorityService $service,
        ServiceRequestLifecycleService $lifecycle
    ) {
        $permission = 'service-requests.priority.update';

        $this->authorization->authorize(
            $request->user(),
            $hotel,
            $outlet,
            $permission,
            $serviceRequest
        );

        $record = DB::transaction(function () use (
            $request, $hotel, $outlet,
            $serviceRequest, $service,
            $lifecycle, $permission
        ) {
            $record = $lifecycle->lockRequest(
                $hotel, $outlet, $serviceRequest
            );

            $this->authorization->authorize(
                $request->user()->fresh() ?? abort(403),
                $hotel,
                $outlet,
                $permission,
                $record
            );

            return $service->change(
                $hotel,
                $outlet,
                $record,
                $request->user(),
                $request->all()
            );
        });

        return $this->resource($record);
    }

    public function escalate(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $serviceRequest,
        ServiceRequestEscalationService $service,
    ): StaffServiceRequestResource {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $this->resource($service->manual($hotel, $outlet, $serviceRequest, $request->user(), $data['reason']));
    }

    public function history(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $serviceRequest
    ) {
        $this->authorization->authorize(
            $request->user(),
            $hotel,
            $outlet,
            'service-requests.history.view',
            $serviceRequest
        );

        return $serviceRequest->histories()
            ->with('performedBy')
            ->latest('id')
            ->paginate(30)
            ->through(fn ($history) => [
                'actor_type' => $history->actor_type,

                'performed_by' => $history->performedBy?->name,

                'event' => $history->event,

                'previous_status' => $history->previous_status,

                'new_status' => $history->new_status,

                'reason' => $history->reason,

                'created_at' => $history->created_at,
            ]);
    }

    private function resource(
        CustomerServiceRequest $request
    ): StaffServiceRequestResource {
        return new StaffServiceRequestResource(
            $request->load([
                'customerSession.outletTable',
                'participant',
                'acknowledgedBy',
            ])
        );
    }
}
