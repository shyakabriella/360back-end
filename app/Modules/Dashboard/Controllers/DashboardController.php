<?php

namespace App\Modules\Dashboard\Controllers;

use App\Domain\HotelManagement\TenantAccess;
use App\Modules\Dashboard\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController
{
    public function __construct(
        private readonly DashboardService $dashboard
    ) {
    }

    private function authorizeDashboard(
        Request $request
    ): void {
        abort_unless(
            $request->user() &&
            $request->user()->isActive() &&
            !$request->user()->must_change_password &&
            app(TenantAccess::class)->platform(
                $request->user(),
                'organizations.create'
            ),
            403,
            'You do not have permission to access this dashboard.'
        );
    }

    private function respond(array $data): JsonResponse
    {
        return response()
            ->json([
                'success' => true,
                'data' => $data,
            ])
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function statistics(
        Request $request
    ): JsonResponse {
        $this->authorizeDashboard($request);

        return $this->respond(
            $this->dashboard->statistics()
        );
    }

    public function charts(
        Request $request
    ): JsonResponse {
        $this->authorizeDashboard($request);

        return $this->respond(
            $this->dashboard->charts()
        );
    }

    public function recentBusinesses(
        Request $request
    ): JsonResponse {
        $this->authorizeDashboard($request);

        $validated = $request->validate([
            'limit' => [
                'sometimes',
                'integer',
                'min:1',
                'max:50',
            ],
        ]);

        return $this->respond(
            $this->dashboard->recentBusinesses(
                (int) ($validated['limit'] ?? 10)
            )
        );
    }

    public function activities(
        Request $request
    ): JsonResponse {
        $this->authorizeDashboard($request);

        $validated = $request->validate([
            'limit' => [
                'sometimes',
                'integer',
                'min:1',
                'max:50',
            ],
        ]);

        return $this->respond(
            $this->dashboard->activities(
                $request->user(),
                (int) ($validated['limit'] ?? 10)
            )
        );
    }
}
