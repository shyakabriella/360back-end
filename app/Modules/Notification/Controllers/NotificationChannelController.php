<?php

namespace App\Modules\Notification\Controllers;

use App\Modules\Notification\Contracts\NotificationTransport;
use App\Modules\Notification\Services\NotificationChannels;
use App\Modules\Notification\Services\NotificationInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class NotificationChannelController
{
    public function __construct(
        private NotificationInbox $inbox,
        private NotificationChannels $channels,
        private NotificationTransport $transport,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'channel' => $this->channel($request),
            'broadcast_enabled' => $this->transport->channel() === 'broadcast',
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function authorize(Request $request): JsonResponse
    {
        $channel = $this->channel($request);
        $valid = $request->validate([
            'channel_name' => ['required', 'string', 'max:120'],
            'socket_id' => ['required', 'string', 'regex:/\A[0-9]{1,20}\.[0-9]{1,20}\z/'],
        ]);
        abort_unless(hash_equals($channel, $valid['channel_name']), 403);
        abort_unless($this->transport->channel() === 'broadcast', 503);

        try {
            $signature = $this->transport->authorize($channel, $valid['socket_id']);
        } catch (Throwable) {
            abort(503, 'The notification broadcast connection is unavailable.');
        }

        return response()->json($signature)->header('Cache-Control', 'private, no-store');
    }

    private function channel(Request $request): string
    {
        $scope = $this->inbox->scope($request);

        return $this->channels->name($scope['hotel']->id, $scope['outlet']->id, $scope['user'], $scope['participant']);
    }
}
