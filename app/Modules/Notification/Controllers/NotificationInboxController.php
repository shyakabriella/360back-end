<?php

namespace App\Modules\Notification\Controllers;

use App\Modules\Notification\Resources\NotificationResource;
use App\Modules\Notification\Services\NotificationInbox;
use App\Modules\Notification\Services\NotificationSettings;
use App\Modules\Notification\Services\NotificationSources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class NotificationInboxController
{
    public function __construct(private NotificationInbox $inbox, private NotificationSettings $settings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $scope = $this->inbox->scope($request);
        $valid = $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
            'category' => ['sometimes', Rule::in(NotificationSources::CATEGORIES)],
            'priority' => ['sometimes', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'read' => ['sometimes', 'boolean'],
            'acknowledged' => ['sometimes', 'boolean'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);
        $query = $this->inbox->query($scope);
        foreach (['category', 'priority'] as $field) {
            if (isset($valid[$field])) {
                $query->where('notice.'.$field, $valid[$field]);
            }
        }
        foreach (['read' => 'read_at', 'acknowledged' => 'acknowledged_at'] as $filter => $column) {
            if (isset($valid[$filter])) {
                $query->whereNull('recipient.'.$column, not: (bool) $valid[$filter]);
            }
        }
        if (isset($valid['from'])) {
            $query->where('notice.created_at', '>=', $valid['from'].' 00:00:00');
        }
        if (isset($valid['to'])) {
            $query->where('notice.created_at', '<=', $valid['to'].' 23:59:59');
        }
        $page = $query->orderByDesc('notice.created_at')->orderByDesc('notice.id')
            ->paginate($valid['per_page'] ?? 25)->appends($valid);
        $settings = $this->settings->effective($scope['hotel']);
        $preferences = $this->preferences($scope);
        $page->through(fn ($row) => $this->withAlerts($row, $settings, $preferences));

        return NotificationResource::collection($page);
    }

    public function show(Request $request): NotificationResource
    {
        $scope = $this->inbox->scope($request);
        $row = $this->inbox->query($scope)->where('notice.public_id', $request->route('publicId'))->firstOrFail();

        return new NotificationResource($this->withAlerts($row, $this->settings->effective($scope['hotel']), $this->preferences($scope)));
    }

    public function history(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request);
        $row = $this->inbox->query($scope)->where('notice.public_id', $request->route('publicId'))->firstOrFail();
        $valid = $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
        ]);

        return response()->json(DB::table('notification_histories')->where('recipient_id', $row->recipient_key)
            ->where('notification_id', $row->id)->orderByDesc('id')
            ->paginate($valid['per_page'] ?? 25, ['event', 'created_at']));
    }

    public function counts(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request);
        $query = $this->inbox->query($scope)->whereNotIn('recipient.status', ['cancelled', 'expired', 'resolved'])
            ->whereNull('notice.resolved_at')->where('notice.expires_at', '>', now());

        return response()->json(['data' => [
            'unread' => (clone $query)->whereNull('recipient.read_at')->count(),
            'pending_acknowledgment' => $query->where('notice.actionable', true)->whereNull('recipient.acknowledged_at')->count(),
        ]]);
    }

    public function action(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request);
        $action = ['read' => 'read', 'unread' => 'unread', 'acknowledge' => 'acknowledged'][$request->route('action')];

        return response()->json(['data' => ['updated' => $this->inbox->mutate($this->inbox->query($scope), [$request->route('publicId')], $action)]]);
    }

    public function bulkRead(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request);
        $valid = $request->validate(['ids' => ['required', 'array', 'list', 'min:1', 'max:100'], 'ids.*' => ['required', 'ulid', 'distinct:ignore_case']]);

        return response()->json(['data' => ['updated' => $this->inbox->mutate($this->inbox->query($scope), $valid['ids'], 'read')]]);
    }

    private function preferences(array $scope): array
    {
        return $scope['user'] === null
            ? ['sound' => true, 'voice' => true, 'language' => null]
            : $this->settings->preference($scope['hotel']->id, $scope['outlet']->id, $scope['user']);
    }

    private function withAlerts(object $row, array $settings, array $preferences): object
    {
        $row->alerts = $this->settings->alerts($row, $settings, $preferences);

        return $row;
    }
}
