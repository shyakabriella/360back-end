<?php

namespace App\Modules\Business\Controllers;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\BusinessProfile;
use App\Models\Hotel;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Business\Services\BusinessInvitationService;
use App\Modules\Business\Services\BusinessOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BusinessController
{
    public function store(
        Request $request,
        BusinessOnboardingService $onboarding
    ): JsonResponse {
        abort_unless(
            app(TenantAccess::class)->platform(
                request()->user(), 'organizations.create'
            ),
            403
        );
        abort_unless(
            app(TenantAccess::class)->platform(
                request()->user(), 'hotels.create'
            ),
            403
        );

        $request->merge([
            'country' => strtoupper($request->input('country', 'RW')),
            'currency' => strtoupper($request->input('currency', 'RWF')),
            'timezone' => $request->input('timezone', 'Africa/Kigali'),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'business_type' => [
                'required',
                Rule::in(array_keys(config('irp_business.types'))),
            ],
            'structure' => [
                'required',
                Rule::in(config('irp_business.structures')),
            ],
            'legal_name' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['required', 'alpha', 'size:2'],
            'currency' => ['required', 'alpha', 'size:3'],
            'timezone' => ['required', 'timezone'],
            'address' => ['nullable', 'string', 'max:500'],
            'location_name' => ['nullable', 'string', 'max:150'],
            'owner_name' => ['required', 'string', 'max:150'],
            'owner_email' => ['required', 'email', 'max:255'],
        ]);

        $registration = $onboarding->register(
            $data, $request->user()
        );

        $registration['invitation_status'] = app(
            BusinessInvitationService::class
        )->send($registration);

        if ($registration['invitation_status'] === 'sent') {
            unset($registration['temporary_password']);
        }

        return response()->json([
            'message' => 'Business and owner account created.',
            'data' => $registration,
        ], 201)->header('Cache-Control', 'private, no-store');
    }

    public function index(): JsonResponse
    {
        abort_unless(
            app(TenantAccess::class)->platform(
                request()->user(), 'organizations.create'
            ),
            403
        );

        return response()->json(
            BusinessProfile::query()
                ->select([
                    'public_id',
                    'business_reference',
                    'display_name',
                    'business_type',
                    'structure',
                    'onboarding_status',
                    'created_at',
                ])
                ->latest('id')
                ->paginate(20)
        );
    }

    public function statistics(): JsonResponse
    {
        abort_unless(
            app(TenantAccess::class)->platform(
                request()->user(), 'organizations.create'
            ),
            403
        );

        return response()->json([
            'data' => [
                'total_businesses' => Organization::count(),
                'active_businesses' => Organization::where(
                    'status', 'active'
                )->count(),
                'suspended_businesses' => Organization::where(
                    'status', 'suspended'
                )->count(),
                'pending_onboarding' => BusinessProfile::where(
                    'onboarding_status', 'pending'
                )->count(),
                'completed_onboarding' => BusinessProfile::where(
                    'onboarding_status', 'completed'
                )->count(),
                'total_locations' => Hotel::count(),
                'total_users' => User::count(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
