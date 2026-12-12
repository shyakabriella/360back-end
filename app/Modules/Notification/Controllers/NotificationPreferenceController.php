<?php

namespace App\Modules\Notification\Controllers;

use App\Modules\Notification\Services\NotificationInbox;
use App\Modules\Notification\Services\NotificationSettings;
use App\Modules\Notification\Services\NotificationStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class NotificationPreferenceController
{
    public function __construct(private NotificationInbox $inbox, private NotificationSettings $settings, private NotificationStore $store) {}

    public function show(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request);

        return response()->json(['data' => $this->settings->preference($scope['hotel']->id, $scope['outlet']->id, $scope['user'])]);
    }

    public function update(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request);
        $valid = $request->validate([
            'sound' => ['sometimes', 'boolean'],
            'voice' => ['sometimes', 'boolean'],
            'language' => ['sometimes', 'nullable', Rule::in(['en', 'fr', 'rw', 'sw'])],
        ]);
        abort_if($valid === [], 422, 'At least one preference is required.');
        $key = ['hotel_id' => $scope['hotel']->id, 'outlet_id' => $scope['outlet']->id, 'user_id' => $scope['user']];

        DB::transaction(function () use ($key, $valid): void {
            DB::table('notification_preferences')->upsert([...$key, ...$valid], array_keys($key), array_keys($valid));
            $this->store->audit((object) $key, 'preferences_updated', actor: $key['user_id']);
        }, 3);

        return response()->json(['data' => $this->settings->preference($key['hotel_id'], $key['outlet_id'], $key['user_id'])]);
    }
}
