<?php

namespace App\Modules\Bar\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\User;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use Illuminate\Support\Facades\Gate;

class BarEmployeeEligibility implements BarStaffEligibilityVerifier
{
    public function __construct(private ?HotelMembershipVerifier $membership = null) {}

    public function isEligible(Hotel $hotel, Outlet $outlet, OutletPreparationStation $station, User $user, string $role): bool
    {
        $outletRoles = match ($role) {
            'bar_manager' => ['manager', 'supervisor'],
            'bartender', 'barista' => ['bartender'],
            'bar_assistant' => ['bartender', 'employee'],
            default => [],
        };

        $ability = match ($role) {
            'bar_manager' => 'bar.tickets.view-all',
            'bartender', 'barista' => 'bar.tickets.accept',
            default => 'bar.tickets.view',
        };

        $user = $user->fresh();

        return $user?->isActive()
            && $outlet->isActive()
            && $outlet->hotel_id === $hotel->id
            && $station->hotel_id === $hotel->id
            && $station->outlet_id === $outlet->id
            && $station->status === 'active'
            && in_array($station->type, ['bar', 'coffee'], true)
            && ($role !== 'bartender' || $station->type === 'bar')
            && ($role !== 'barista' || $station->type === 'coffee')
            && $this->membership?->isActiveMember($hotel, $user)
            && $outlet->memberships()->where('user_id', $user->id)
                ->where('status', 'active')->whereNull('ended_at')->whereIn('assignment_type', $outletRoles)->exists()
            && ($station->department_id === null || $station->department()->where('hotel_id', $hotel->id)
                ->where('status', 'active')->whereHas('memberships', fn ($query) => $query->where('user_id', $user->id)
                ->where('status', 'active')->whereNull('ended_at'))->exists())
            && Gate::forUser($user)->allows($ability, [$hotel, $outlet]);
    }
}
