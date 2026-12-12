<?php

namespace App\Modules\Notification\Services;

final class NotificationChannels
{
    public function name(int $hotel, int $outlet, ?int $user, ?int $participant): string
    {
        $identity = $user === null ? 'participant:'.$participant : 'employee:'.$user;
        $key = hash_hmac('sha256', $hotel.':'.$outlet.':'.$identity, config('app.key'));

        return 'private-irp.notifications.'.$key;
    }
}
