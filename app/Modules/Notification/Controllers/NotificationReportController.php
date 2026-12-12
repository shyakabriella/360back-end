<?php

namespace App\Modules\Notification\Controllers;

use App\Modules\Notification\Services\NotificationInbox;
use App\Modules\Notification\Services\NotificationStore;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NotificationReportController
{
    public function __construct(private NotificationInbox $inbox, private NotificationStore $store) {}

    public function summary(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request, 'notifications.report');
        $notices = $this->scopedNotices($scope);
        $recipients = $this->store->recipients()->whereIn('notice.id', (clone $notices)->select('id'));
        $seconds = match (DB::getDriverName()) {
            'sqlite' => "strftime('%s', recipient.acknowledged_at) - strftime('%s', notice.created_at)",
            'pgsql' => 'EXTRACT(EPOCH FROM recipient.acknowledged_at - notice.created_at)',
            default => 'TIMESTAMPDIFF(SECOND, notice.created_at, recipient.acknowledged_at)',
        };
        $counts = (clone $recipients)->select([])->selectRaw("
            COUNT(CASE WHEN recipient.status IN ('pending', 'processing') THEN 1 END) AS pending,
            COUNT(recipient.accepted_at) AS transport_accepted,
            COUNT(CASE WHEN recipient.status = 'failed' THEN 1 END) AS failed,
            COUNT(recipient.read_at) AS read_count,
            COUNT(recipient.acknowledged_at) AS acknowledged,
            AVG($seconds) AS average_acknowledgment_seconds,
            COUNT(CASE WHEN notice.priority = 'urgent' AND notice.actionable AND notice.resolved_at IS NULL
                AND notice.expires_at > ? AND recipient.acknowledged_at IS NULL
                AND recipient.status NOT IN ('expired','cancelled','resolved') THEN 1 END) AS pending_urgent
        ", [now()])->first();

        $counts->created = (clone $notices)->count();
        $counts->escalation_notifications = (clone $notices)->where('category', 'escalation')->count();
        $counts->retry_attempts = $this->historyQuery($scope)->where('event', 'retry_attempt')->count();

        return response()->json(['data' => $counts]);
    }

    public function failures(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request, 'notifications.report');
        $scopeIds = $this->scopedNotices($scope)->select('id');

        return response()->json($this->store->recipients()->whereIn('notice.id', $scopeIds)
            ->join('notification_delivery_attempts as attempt', 'attempt.recipient_id', '=', 'recipient.id')
            ->whereIn('attempt.outcome', ['failed', 'lease_expired'])
            ->select('notice.public_id', 'notice.category', 'notice.type', 'attempt.sequence',
                'attempt.channel', 'attempt.outcome', 'attempt.created_at', 'attempt.finished_at')
            ->orderByDesc('attempt.id')->paginate($this->pageSize($request)));
    }

    public function history(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request, 'notifications.report');

        return response()->json($this->historyQuery($scope)->orderByDesc('history.id')
            ->paginate($this->pageSize($request), ['notice.public_id', 'history.event', 'history.created_at']));
    }

    public function retry(Request $request): JsonResponse
    {
        $scope = $this->inbox->scope($request, 'notifications.retry');
        $publicId = $request->route('publicId');

        $updated = DB::transaction(function () use ($scope, $publicId): int {
            $notice = $this->scopedNotices($scope)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $query = DB::table('notification_recipients')->where('notification_id', $notice->id)
                ->where('status', 'failed')->whereNull('acknowledged_at')->whereNull('due_at')
                ->where('retry_count', '<', 5);
            abort_if($notice->resolved_at !== null || $notice->expires_at <= now()->toDateTimeString(), 409);
            $updated = $query->update(['due_at' => now()]);
            if ($updated > 0) {
                $this->store->audit($notice, 'retry_requested', actor: $scope['user']);
            }

            return $updated;
        }, 3);

        return response()->json(['data' => ['scheduled' => $updated]]);
    }

    private function scopedNotices(array $scope): Builder
    {
        return DB::table('operational_notifications')->where('hotel_id', $scope['hotel']->id)->where('outlet_id', $scope['outlet']->id);
    }

    private function historyQuery(array $scope): Builder
    {
        return DB::table('notification_histories as history')
            ->leftJoin('operational_notifications as notice', 'notice.id', '=', 'history.notification_id')
            ->where('history.hotel_id', $scope['hotel']->id)->where('history.outlet_id', $scope['outlet']->id);
    }

    private function pageSize(Request $request): int
    {
        $valid = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100'], 'page' => ['sometimes', 'integer', 'between:1,10000']]);

        return (int) ($valid['per_page'] ?? 25);
    }
}
