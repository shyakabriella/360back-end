<?php

namespace App\Modules\Notification\Services;

use App\Models\CustomerSessionParticipant;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\CustomerSession\Services\ParticipantAccessRules;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Gate;

final class NotificationAccess
{
    public function __construct(private Container $container, private ParticipantAccessRules $participants) {}

    public function employee(User $user, Hotel $hotel, Outlet $outlet, string $ability = 'notifications.view'): bool
    {
        return $user->isActive()
            && ! $user->must_change_password
            && (int) $outlet->hotel_id === (int) $hotel->id
            && $outlet->isActive()
            && $this->container->bound(HotelMembershipVerifier::class)
            && $this->container->make(HotelMembershipVerifier::class)->isActiveMember($hotel, $user)
            && $this->members($outlet)->where('user_id', $user->id)->exists()
            && Gate::forUser($user)->allows($ability, [$hotel, $outlet]);
    }

    public function participant(CustomerSessionParticipant $participant): bool
    {
        $session = $participant->customerSession;

        return $session && $this->participants->canAccess($participant, $session)
            && $session->outlet?->isActive()
            && (int) $session->outlet->hotel_id === (int) $session->hotel_id
            && $session->hotel && $this->container->bound(HotelQrAccessVerifier::class)
            && $this->container->make(HotelQrAccessVerifier::class)->allowsQrAccess($session->hotel);
    }

    public function members(Outlet $outlet): HasMany
    {
        return $outlet->memberships()->where('status', 'active')->whereNull('ended_at')
            ->where(fn ($query) => $query->whereNull('assigned_at')->orWhere('assigned_at', '<=', now()));
    }
}
