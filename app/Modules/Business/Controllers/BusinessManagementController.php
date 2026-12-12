<?php

namespace App\Modules\Business\Controllers;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\BusinessProfile;
use App\Models\User;
use App\Modules\Business\Services\BusinessInvitationService;
use App\Modules\Business\Services\BusinessModuleAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessManagementController
{
    private function authorizePlatform(Request $request): void
    {
        abort_unless(
            app(TenantAccess::class)->platform(
                $request->user(),
                'organizations.create'
            ),
            403
        );
    }

    public function invitation(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $this->authorizePlatform($request);

        $owner = User::query()->find(
            $business->owner_user_id
        );

        return response()->json([
            'data' => [
                'business_id' => $business->public_id,
                'owner_email' => $owner?->email,
                'account_status' => $owner
                    ? ($owner->must_change_password
                        ? 'awaiting_activation'
                        : 'activated')
                    : 'unassigned',
                'invitation_status' => $business->invitation_status,
                'attempts' => $business->invitation_attempts,
                'last_attempt_at' => $business->invitation_last_attempt_at,
                'sent_at' => $business->invitation_sent_at,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function resend(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $this->authorizePlatform($request);

        $status = app(BusinessInvitationService::class)
            ->sendForBusiness($business);

        ModuleOneAudit::record(
            $request->user(),
            'business.invitation_resent',
            $business->public_id
        );

        return response()->json([
            'data' => [
                'invitation_status' => $status,
                'attempts' => $business->refresh()->invitation_attempts,
            ],
        ], match ($status) {
            'throttled' => 429,
            'unavailable' => 422,
            default => 200,
        })->header('Cache-Control', 'private, no-store');
    }

    public function modules(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $this->authorizePlatform($request);

        $access = app(BusinessModuleAccess::class);

        return response()->json([
            'data' => [
                'business_id' => $business->public_id,
                'available_modules' => $access->catalog(),
                'enabled_modules' => $access->enabled($business),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updateModules(
        Request $request,
        BusinessProfile $business
    ): JsonResponse {
        $this->authorizePlatform($request);

        $catalog = array_keys(
            app(BusinessModuleAccess::class)->catalog()
        );

        $data = $request->validate([
            'enabled_modules' => [
                'present',
                'array',
            ],
            'enabled_modules.*' => [
                'string',
                'distinct',
                Rule::in($catalog),
            ],
        ]);

        DB::transaction(function () use (
            $request,
            $business,
            $data
        ): void {
            BusinessProfile::query()
                ->lockForUpdate()
                ->findOrFail($business->id)
                ->forceFill([
                    'enabled_modules' => array_values(
                        $data['enabled_modules']
                    ),
                ])->save();

            ModuleOneAudit::record(
                $request->user(),
                'business.modules_updated',
                $business->public_id
            );
        });

        return $this->modules(
            $request,
            $business->refresh()
        );
    }
}
