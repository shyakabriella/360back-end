<?php

namespace App\Modules\Authentication\Resources;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\User;
use App\Modules\Business\Services\BusinessWorkspaceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin User */
class AuthenticatedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'name' => $this->name,

            'email' => $this->email,

            'role' => $this->when(! $this->must_change_password && $this->resource->tokenCan('*'), fn () => app(TenantAccess::class)->accountRoles($this->resource)),
            'photo' => $this->when($request->isMethod('get') && $request->is('api/v1/auth/me') && ! $this->must_change_password && $this->resource->tokenCan('*'), function (): ?string {
                $bytes = Storage::disk('local')->get($this->resource->profilePhotoPath());

                return $bytes ? 'data:image/jpeg;base64,'.base64_encode($bytes) : null;
            }),
            'status' => $this->status,

            'email_verified_at' => $this->email_verified_at,

            'last_login_at' => $this->last_login_at,

            'must_change_password' => (bool) $this->must_change_password,

            'created_at' => $this->created_at,

            'capabilities' => ['module01' => $this->moduleOneCapabilities()],

            'workspace' => app(BusinessWorkspaceService::class)
                ->resolve($this->resource),
        ];
    }

    /** @return array{view_organizations: bool, create_organizations: bool, view_hotels: bool, create_hotels: bool, view_platform_roles: bool, view_platform_permissions: bool} */
    private function moduleOneCapabilities(): array
    {
        if ($this->resource->isActive() && ! $this->resource->must_change_password && $this->resource->tokenCan('module01')) {
            return app(TenantAccess::class)->navigationCapabilities($this->resource);
        }

        return [
            'view_organizations' => false,
            'create_organizations' => false,
            'view_hotels' => false,
            'create_hotels' => false,
            'view_departments' => false,
            'view_outlets' => false,
            'view_tables' => false,
            'view_qr_codes' => false,
            'view_customer_sessions' => false,
            'view_menu' => false,
            'view_service_requests' => false,
            'view_platform_roles' => false,
            'view_platform_permissions' => false,
        ];
    }
}
