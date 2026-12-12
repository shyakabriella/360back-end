<?php

namespace App\Modules\Notification\Services;

use App\Modules\Notification\Contracts\NotificationTransport;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Http\Request;
use LogicException;

final class LaravelNotificationTransport implements NotificationTransport
{
    public function __construct(private BroadcastManager $broadcast) {}

    public function channel(): string
    {
        return config('operational_notifications.broadcast_connection') ? 'broadcast' : 'inbox';
    }

    public function send(string $channel, string $notification, int $sequence): void
    {
        if ($this->channel() === 'inbox') {
            return;
        }

        $this->driver()->broadcast([$channel], 'notification.available', [
            'public_id' => $notification,
            'sequence' => $sequence,
        ]);
    }

    public function authorize(string $channel, string $socket): array
    {
        $driver = $this->driver();

        return $driver->validAuthenticationResponse(new Request(request: [
            'channel_name' => $channel, 'socket_id' => $socket,
        ]), true);
    }

    private function driver(): PusherBroadcaster
    {
        $driver = $this->broadcast->connection(config('operational_notifications.broadcast_connection'));

        if (! $driver instanceof PusherBroadcaster) {
            throw new LogicException('A Pusher-compatible broadcast connection is required.');
        }

        return $driver;
    }
}
