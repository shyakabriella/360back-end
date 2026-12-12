<?php

namespace App\Modules\CustomerSession\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Modules\CustomerSession\Resources\CustomerSessionResource;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\CustomerSession\Services\SessionLifecycleService;
use App\Modules\Outlet\Services\OutletAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffCustomerSessionController extends Controller
{
    public function index(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $this->authorizeScope(
            'customer-sessions.view', $hotel, $outlet
        );

        $data = $request->validate([
            'status' => [
                'nullable',
                Rule::in(config('customer_sessions.statuses')),
            ],
        ]);

        $sessions = CustomerSession::query()
            ->with('outletTable')
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status)
            )
            ->latest('id')
            ->paginate(20);

        return CustomerSessionResource::collection($sessions);
    }

    public function show(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session
    ) {
        $this->authorizeScope(
            'customer-sessions.view', $hotel, $outlet, $session
        );

        return new CustomerSessionResource($session->load('outletTable'));
    }

    public function approve(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        SessionApprovalService $service
    ) {
        $this->authorizeScope(
            'customer-sessions.approve', $hotel, $outlet, $session
        );

        return new CustomerSessionResource(
            $service->approve(
                $hotel, $outlet, $session, $request->user()
            )
        );
    }

    public function reject(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        SessionApprovalService $service
    ) {
        $this->authorizeScope(
            'customer-sessions.reject', $hotel, $outlet, $session
        );

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return new CustomerSessionResource(
            $service->reject(
                $hotel, $outlet, $session,
                $request->user(), $data['reason']
            )
        );
    }

    public function requestPayment(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        SessionLifecycleService $service
    ) {
        $this->authorizeScope(
            'customer-sessions.payment.request',
            $hotel, $outlet, $session
        );

        return new CustomerSessionResource(
            $service->requestPayment(
                $hotel, $outlet, $session, $request->user()
            )
        );
    }

    public function close(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        SessionLifecycleService $service
    ) {
        $data = $request->validate([
            'status' => ['required', 'in:completed,cancelled'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $permission = $data['status'] === 'completed'
            ? 'customer-sessions.complete'
            : 'customer-sessions.cancel';

        $this->authorizeScope(
            $permission, $hotel, $outlet, $session
        );

        return new CustomerSessionResource(
            $service->close(
                $hotel, $outlet, $session,
                $request->user(),
                $data['status'],
                $data['reason']
            )
        );
    }

    public function history(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session
    ) {
        $this->authorizeScope(
            'customer-sessions.history.view',
            $hotel, $outlet, $session
        );

        return response()->json([
            'data' => $session->histories()
                ->latest('id')
                ->paginate(20),
        ]);
    }

    private function authorizeScope(
        string $permission,
        Hotel $hotel,
        Outlet $outlet,
        ?CustomerSession $session = null
    ): void {
        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        app(OutletAccess::class)->authorize(
            $permission,
            $hotel,
            $outlet
        );

        if ($session) {
            abort_unless(
                (int) $session->hotel_id === (int) $hotel->id &&
                (int) $session->outlet_id === (int) $outlet->id,
                404
            );
        }
    }
}
