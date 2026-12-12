<?php

namespace App\Modules\Outlet\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class OutletAccess
{
    public function visible(Builder $query, User $user, Hotel $hotel): Builder
    {
        $query->forHotel($hotel->getKey());
        if ($user->can('outlets.create', $hotel)) {
            return $query;
        }

        return $query->whereHas('memberships', fn (Builder $members) => $members
            ->where('user_id', $user->getKey())->where('status', 'active'));
    }

    public function authorize(string $permission, Hotel $hotel, Outlet $outlet): void
    {
        Gate::authorize($permission, $hotel);
        abort_unless($this->visible(Outlet::query(), auth()->user(), $hotel)
            ->whereKey($outlet->getKey())->exists(), 404);
    }
}
