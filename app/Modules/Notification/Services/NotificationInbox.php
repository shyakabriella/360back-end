<?php

namespace App\Modules\Notification\Services;

use App\Models\CustomerSessionParticipant;
use App\Models\Hotel;
use App\Models\Outlet;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NotificationInbox
{
    public function __construct(private NotificationStore $store, private NotificationAccess $access, private RecipientResolver $resolver) {}

    /** @return array{hotel:Hotel, outlet:Outlet, user:?int, participant:?int} */
    public function scope(Request $request, string $ability = 'notifications.view'): array
    {
        $participant = $request->attributes->get('customer_participant');
        if ($participant instanceof CustomerSessionParticipant) {
            abort_unless($this->access->participant($participant), 403);
            $session = $participant->customerSession;

            return ['hotel' => $session->hotel, 'outlet' => $session->outlet, 'user' => null, 'participant' => $participant->id];
        }

        abort_unless(class_exists(Hotel::class), 503);
        $hotel = Hotel::query()->where('public_id', $request->route('hotel'))->firstOrFail();
        $outlet = Outlet::query()->where('hotel_id', $hotel->id)->where('public_id', $request->route('outlet'))->firstOrFail();
        $user = $request->user();
        abort_unless($this->access->employee($user, $hotel, $outlet, $ability), 403);

        return ['hotel' => $hotel, 'outlet' => $outlet, 'user' => $user->id, 'participant' => null];
    }

    public function query(array $scope): Builder
    {
        $query = $this->store->recipients()->where('notice.hotel_id', $scope['hotel']->id)
            ->where('notice.outlet_id', $scope['outlet']->id);

        if ($scope['user'] !== null) {
            return $query->where('recipient.user_id', $scope['user'])->whereNull('recipient.participant_id');
        }

        return $query->where('recipient.participant_id', $scope['participant'])->whereNull('recipient.user_id');
    }

    public function mutate(Builder $query, array $ids, string $action): int
    {
        return DB::transaction(function () use ($query, $ids, $action): int {
            $rows = $query->whereIn('notice.public_id', $ids)->orderBy('notice.id')->lockForUpdate()->get();
            abort_unless($rows->count() === count($ids), 404);
            $changed = 0;
            foreach ($rows as $row) {
                $eligible = (bool) $row->actionable && $row->resolved_at === null
                    && $row->expires_at > now()->toDateTimeString()
                    && ! in_array($row->status, ['cancelled', 'expired', 'resolved'], true);
                if ($action === 'acknowledged' && $row->acknowledged_at === null && $eligible) {
                    $source = DB::table('notification_outbox')->where('id', $row->outbox_id)->value('source');
                    $resolution = $this->resolver->resolve($row, $source);
                    $eligible = ! $resolution['resolved'] && collect($resolution['identities'])->contains(
                        fn (array $identity): bool => $row->user_id !== null
                            ? ($identity['user_id'] ?? null) === $row->user_id
                            : ($identity['participant_id'] ?? null) === $row->participant_id
                    );
                }
                $attributes = match ($action) {
                    'read' => $row->read_at === null ? ['read_at' => now()] : [],
                    'unread' => $row->read_at !== null ? ['read_at' => null] : [],
                    'acknowledged' => $row->acknowledged_at === null && $eligible
                        ? ['acknowledged_at' => now(), 'due_at' => null] : [],
                };
                abort_if($action === 'acknowledged' && $row->acknowledged_at === null && ! $eligible, 409);

                if ($attributes !== []) {
                    DB::table('notification_recipients')->where('id', $row->recipient_key)->update($attributes);
                    $this->store->audit($row, $action, $row->recipient_key);
                    $changed++;
                }
            }

            return $changed;
        }, 3);
    }
}
