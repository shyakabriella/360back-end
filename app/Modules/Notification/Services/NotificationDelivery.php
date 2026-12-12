<?php

namespace App\Modules\Notification\Services;

use App\Models\Hotel;
use App\Modules\Notification\Contracts\NotificationTransport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class NotificationDelivery
{
    private const RETRY_DELAYS = [15, 60, 180];

    public function __construct(
        private NotificationStore $store,
        private RecipientResolver $resolver,
        private NotificationSettings $settings,
        private NotificationChannels $channels,
        private NotificationTransport $transport,
    ) {}

    public function deliver(int $recipient): void
    {
        $claimed = $this->claim($recipient);
        if ($claimed === null) {
            return;
        }

        $accepted = false;
        try {
            $this->transport->send(
                $this->channels->name($claimed->hotel_id, $claimed->outlet_id, $claimed->user_id, $claimed->participant_id),
                $claimed->public_id,
                $claimed->sequence
            );
            $accepted = true;
        } catch (Throwable) {
            // The attempt ledger records transport failures without storing provider credentials or exceptions.
        }

        $this->finish($claimed, $accepted);
    }

    private function claim(int $recipient): ?object
    {
        return DB::transaction(function () use ($recipient): ?object {
            $candidate = $this->store->recipients()->where('recipient.id', $recipient)->first();

            if ($candidate === null) {
                return null;
            }

            DB::table('operational_notifications')->lockForUpdate()->find($candidate->id);
            $row = $this->store->recipients()->where('recipient.id', $recipient)->first();
            $recover = $row->status === 'processing' && $row->lease_until <= now()->toDateTimeString();
            if (! $recover && (! in_array($row->status, ['pending', 'accepted', 'failed'], true)
                || $row->due_at === null || $row->due_at > now()->toDateTimeString())) {
                return null;
            }

            $source = DB::table('notification_outbox')->where('id', $row->outbox_id)->value('source');
            $resolution = $this->resolver->resolve($row, $source);
            $hotel = class_exists(Hotel::class) ? Hotel::query()->find($row->hotel_id) : null;
            $settings = $hotel ? $this->settings->effective($hotel)['notifications'] : [];
            $authorized = collect($resolution['identities'])->contains(fn (array $identity) => $row->user_id !== null
                ? ($identity['user_id'] ?? null) === $row->user_id
                : ($identity['participant_id'] ?? null) === $row->participant_id);

            if ($recover) {
                $this->attempt($row)->where('outcome', 'processing')->update(['outcome' => 'lease_expired', 'finished_at' => now()]);
                $this->store->audit($row, 'lease_expired', $recipient);
            }

            $status = match (true) {
                $row->expires_at <= now()->toDateTimeString() => 'expired',
                $resolution['resolved'] || $row->resolved_at !== null => 'resolved',
                ! $authorized || empty($settings['enabled']) || ($row->category === 'escalation' && empty($settings['escalation_enabled'])) => 'cancelled',
                $recover && $row->retry_count >= count(self::RETRY_DELAYS) => 'failed',
                default => null,
            };

            if ($status !== null) {
                $this->close($row, $status);

                return null;
            }

            if ($row->acknowledged_at !== null && $row->actionable) {
                $this->close($row, $row->accepted_at ? 'accepted' : 'cancelled');

                return null;
            }

            $repeat = $row->status === 'accepted';
            $row->sequence += $repeat || $recover || $row->status === 'failed' ? 1 : 0;
            $row->retry_count = $repeat ? 0 : $row->retry_count + ($recover || $row->status === 'failed' ? 1 : 0);
            $row->repeat_count += (int) $repeat;
            $row->lease_token = (string) Str::ulid();
            DB::table('notification_recipients')->where('id', $recipient)->update([
                'status' => 'processing', 'lease_token' => $row->lease_token, 'lease_until' => now()->addSeconds(75),
                'sequence' => $row->sequence, 'retry_count' => $row->retry_count, 'repeat_count' => $row->repeat_count,
                'due_at' => null,
            ]);
            DB::table('notification_delivery_attempts')->insert([
                'recipient_id' => $recipient, 'sequence' => $row->sequence, 'channel' => $this->transport->channel(),
                'outcome' => 'processing', 'created_at' => now(),
            ]);
            $this->store->audit($row, $repeat ? 'repeat_attempt' : ($row->retry_count ? 'retry_attempt' : 'delivery_attempt'), $recipient);

            return $row;
        }, 3);
    }

    private function finish(object $claimed, bool $accepted): void
    {
        DB::transaction(function () use ($claimed, $accepted): void {
            DB::table('operational_notifications')->lockForUpdate()->find($claimed->id);
            $row = $this->store->recipients()->where('recipient.id', $claimed->recipient_key)->first();
            $outcome = $accepted ? 'accepted' : 'failed';
            $this->attempt($claimed)->where('outcome', 'processing')->update(['outcome' => $outcome, 'finished_at' => now()]);
            $this->store->audit($claimed, $accepted ? 'transport_accepted' : 'delivery_failed', $claimed->recipient_key);

            if ($row === null || $row->lease_token !== $claimed->lease_token || $row->status !== 'processing') {
                return;
            }

            $due = null;
            if ($row->acknowledged_at === null && $row->resolved_at === null) {
                $delay = self::RETRY_DELAYS[$row->retry_count] ?? null;
                if ($accepted) {
                    $hotel = Hotel::query()->findOrFail($row->hotel_id);
                    $delay = $row->actionable && $row->repeat_count < 5 && $this->transport->channel() !== 'inbox'
                        ? $this->settings->effective($hotel)['notifications']['repeat_alert_seconds'] : null;
                }
                if ($delay !== null && now()->addSeconds($delay)->toDateTimeString() < $row->expires_at) {
                    $due = now()->addSeconds($delay);
                }
            }

            DB::table('notification_recipients')->where('id', $claimed->recipient_key)->update([
                'status' => $outcome,
                'accepted_at' => $accepted ? ($row->accepted_at ?? now()) : $row->accepted_at,
                'due_at' => $due, 'lease_token' => null, 'lease_until' => null,
            ]);
        }, 3);
    }

    private function close(object $row, string $status): void
    {
        DB::table('notification_recipients')->where('id', $row->recipient_key)->update([
            'status' => $status, 'due_at' => null, 'lease_token' => null, 'lease_until' => null,
        ]);
        $this->store->audit($row, $status, $row->recipient_key);
    }

    private function attempt(object $row): Builder
    {
        return DB::table('notification_delivery_attempts')->where('recipient_id', $row->recipient_key)->where('sequence', $row->sequence);
    }
}
