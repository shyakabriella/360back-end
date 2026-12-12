<?php

namespace App\Modules\Notification\Services;

use App\Models\Hotel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NotificationStore
{
    public function __construct(private NotificationSources $sources, private RecipientResolver $resolver, private NotificationSettings $settings) {}

    public function materialize(int $id): ?int
    {
        return DB::transaction(function () use ($id): ?int {
            $entry = DB::table('notification_outbox')->whereNull('processed_at')->whereNull('failed_at')
                ->where('available_at', '<=', now())->lockForUpdate()->find($id);

            if ($entry === null) {
                return null;
            }

            $notificationId = null;
            $attributes = $this->sources->notification($entry);
            if ($attributes !== null && $attributes['expires_at']->isFuture()) {
                $hotel = class_exists(Hotel::class) ? Hotel::query()->find($attributes['hotel_id']) : null;

                if ($hotel === null) {
                    throw new \RuntimeException('The notification hotel domain is unavailable.');
                }
                $flags = $this->settings->effective($hotel)['notifications'];
                if ($flags['enabled'] && ($attributes['category'] !== 'escalation' || $flags['escalation_enabled'])) {
                    $notificationId = DB::table('operational_notifications')->insertGetId([
                        ...$attributes, 'check_at' => $attributes['actionable'] ? now() : $attributes['expires_at'],
                        'outbox_id' => $entry->id, 'public_id' => (string) Str::ulid(),
                    ]);
                    $notice = DB::table('operational_notifications')->find($notificationId);
                    $this->audit($notice, $notice->category === 'escalation' ? 'escalation_created' : 'created');
                    $this->refreshRecipients($notice, $entry->source);
                }
            }

            DB::table('notification_outbox')->where('id', $entry->id)->update(['processed_at' => now()]);

            return $notificationId;
        }, 3);
    }

    public function refreshRecipients(object $notice, string $source): void
    {
        if ($notice->resolved_at !== null) {
            return;
        }

        if ($notice->expires_at <= now()->toDateTimeString()) {
            DB::table('operational_notifications')->where('id', $notice->id)->update(['check_at' => null]);
            DB::table('notification_recipients')->where('notification_id', $notice->id)
                ->whereNotIn('status', ['cancelled', 'resolved', 'expired'])->update([
                    'status' => 'expired', 'due_at' => null, 'lease_token' => null, 'lease_until' => null,
                ]);
            $this->audit($notice, 'expired');

            return;
        }

        $resolution = $this->resolver->resolve($notice, $source);
        if ($resolution['resolved']) {
            DB::table('operational_notifications')->where('id', $notice->id)->update(['resolved_at' => now(), 'check_at' => null]);
            DB::table('notification_recipients')->where('notification_id', $notice->id)
                ->whereNotIn('status', ['cancelled', 'expired'])->update([
                    'status' => 'resolved', 'due_at' => null, 'lease_token' => null, 'lease_until' => null,
                ]);
            $this->audit($notice, 'resolved');

            return;
        }

        DB::table('operational_notifications')->where('id', $notice->id)->update([
            'check_at' => $notice->actionable ? min(now()->addSeconds(30)->toDateTimeString(), $notice->expires_at) : $notice->expires_at,
        ]);

        $current = DB::table('notification_recipients')->where('notification_id', $notice->id)
            ->whereNotIn('status', ['cancelled', 'expired', 'resolved']);
        $employeeIds = array_column($resolution['identities'], 'user_id');
        $participantIds = array_column($resolution['identities'], 'participant_id');
        $obsolete = $current->where(fn ($query) => $query
            ->where(fn ($query) => $query->whereNotNull('user_id')->whereNotIn('user_id', $employeeIds))
            ->orWhere(fn ($query) => $query->whereNotNull('participant_id')->whereNotIn('participant_id', $participantIds)));
        foreach ($obsolete->pluck('id') as $recipient) {
            DB::table('notification_recipients')->where('id', $recipient)->update([
                'status' => 'cancelled', 'due_at' => null, 'lease_token' => null, 'lease_until' => null,
            ]);
            $this->audit($notice, 'cancelled', $recipient);
        }

        foreach ($resolution['identities'] as $identity) {
            $field = array_key_first($identity);
            $recipient = DB::table('notification_recipients')->where('notification_id', $notice->id)->where($field, $identity[$field]);
            if (! $recipient->exists()) {
                DB::table('notification_recipients')->insert(['notification_id' => $notice->id, ...$identity, 'due_at' => now()]);
                $this->audit($notice, 'recipient_assigned');
            }
        }
    }

    public function recipients(): Builder
    {
        return DB::table('notification_recipients as recipient')
            ->join('operational_notifications as notice', 'notice.id', '=', 'recipient.notification_id')
            ->select('notice.*', 'recipient.id as recipient_key', 'recipient.user_id', 'recipient.participant_id',
                'recipient.status', 'recipient.read_at', 'recipient.acknowledged_at', 'recipient.accepted_at',
                'recipient.due_at', 'recipient.lease_until', 'recipient.lease_token', 'recipient.sequence',
                'recipient.retry_count', 'recipient.repeat_count');
    }

    public function audit(object $notice, string $event, ?int $recipient = null, ?int $actor = null): void
    {
        DB::table('notification_histories')->insert([
            'notification_id' => $notice->id ?? null,
            'recipient_id' => $recipient,
            'actor_id' => $actor,
            'hotel_id' => $notice->hotel_id,
            'outlet_id' => $notice->outlet_id,
            'event' => $event,
            'created_at' => now(),
        ]);
    }
}
