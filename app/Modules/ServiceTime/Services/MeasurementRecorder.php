<?php

namespace App\Modules\ServiceTime\Services;

use App\Modules\ServiceTime\Events\ServiceTargetBreached;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MeasurementRecorder
{
    public function __construct(private TargetResolver $targets) {}

    /**
     * Called within the source projector transaction with the source row locked.
     */
    public function record(
        array $scope, string $source, int $history, string $subject, string $category, string $type,
        ?CarbonImmutable $start, ?CarbonImmutable $end, ?CarbonImmutable $cancelled, ?string $reason,
        ?int $employee, ?CarbonImmutable $sourceDeadline, ?int $estimate, bool $sourcePolicy, bool $liveCapture = false,
    ): void {
        $identity = ['source' => $source, 'subject_public_id' => $subject, 'measurement_type' => $type];
        $current = $this->measurements()->where($identity)->lockForUpdate()->first();

        if ($current !== null && ! in_array($current->status, ['running', 'invalid'], true)) {
            return;
        }
        if ($current?->terminal_reason === 'invalidated') {
            return;
        }

        $now = Timing::instant(now());
        $cancel = $cancelled !== null && ($end === null || $end->greaterThan($cancelled));
        $finish = $cancel ? $cancelled : $end;
        $gross = $start && $finish ? Timing::elapsed($start, $finish) : null;
        $missingEnd = $finish === null && in_array($reason, ['cancelled', 'rejected', 'expired'], true);
        $invalid = $missingEnd || $start === null || $start->greaterThan($now) || ($finish && ($gross === null || $finish->greaterThan($now)));
        $status = match (true) {
            $invalid => 'invalid',
            $cancel && $reason === 'rejected' => 'rejected',
            $cancel => 'cancelled',
            $finish !== null => 'completed',
            default => 'running',
        };

        if ($current?->started_at !== null) {
            $scope = array_intersect_key((array) $current, $scope);
            $category = $current->category;
            $start = Timing::instant($current->started_at);
            $gross = $finish ? Timing::elapsed($start, $finish) : null;
            if ($finish && $gross === null) {
                $invalid = true;
                $status = 'invalid';
            }
        }

        $snapshot = $current?->started_at !== null ? [
            'target_id' => $current->target_id, 'target_policy' => $current->target_policy,
            'target_seconds' => $current->target_seconds, 'deadline_at' => $current->deadline_at,
        ] : $this->snapshot($scope, $type, $category, $start, $sourceDeadline, $sourcePolicy);

        $values = [
            ...$scope, ...$snapshot, 'source_history_id' => $history, 'category' => $category,
            'employee_id' => $employee, 'estimate_seconds' => $current?->estimate_seconds ?? $estimate,
            'started_at' => $start?->toDateTimeString(), 'ended_at' => $finish?->toDateTimeString(),
            'gross_seconds' => $invalid ? null : $gross, 'net_seconds' => $invalid ? null : $gross,
            'delay_seconds' => $invalid || $gross === null ? null : Timing::delay($gross, $snapshot['target_seconds']),
            'status' => $status, 'data_quality' => match (true) {
                $missingEnd => 'missing_end',
                $start === null => 'missing_start',
                $invalid => 'invalid_timestamp',
                default => 'verified',
            },
            'terminal_reason' => $cancel || $missingEnd ? $reason : null,
        ];

        if ($current !== null) {
            $changes = array_diff_assoc(
                array_diff_key($values, ['source_history_id' => true]),
                array_diff_key((array) $current, ['source_history_id' => true]),
            );
            if ($changes === []) {
                return;
            }
            $id = $current->id;
            $this->measurements()->where('id', $id)->update($values + ['updated_at' => $now]);
        } else {
            $id = $this->measurements()->insertGetId($identity + $values + [
                'live_capture' => $liveCapture, 'public_id' => (string) Str::ulid(), 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $this->audit($id, $current === null ? 'recorded' : 'source_updated', [
            'source_history_id' => $history, 'previous_status' => $current?->status,
            'status' => $status, 'started_at' => $values['started_at'], 'ended_at' => $values['ended_at'],
            'target_seconds' => $snapshot['target_seconds'], 'target_policy' => $snapshot['target_policy'],
            'employee_id' => $employee, 'estimate_seconds' => $values['estimate_seconds'],
        ]);
        if ($finish !== null && ! $invalid) {
            $this->observeBreach($this->measurements()->find($id), $finish, false);
        }
    }

    public function observeBreach(object $measurement, CarbonImmutable $asOf, bool $publish): void
    {
        $deadline = Timing::instant($measurement->deadline_at);
        $delay = $deadline ? Timing::elapsed($deadline, $asOf) : null;
        $breaches = DB::table('service_time_breaches')->where('measurement_id', $measurement->id);
        $existing = $breaches->first();
        $resolved = $measurement->status !== 'running';
        if ($existing !== null) {
            if ($resolved && $existing->resolved_at === null) {
                $breaches->update(['resolved_at' => $asOf, 'delay_seconds' => $delay ?? 0]);
                $this->audit($measurement->id, 'breach_resolved', ['delay_seconds' => $delay ?? 0]);
            }

            return;
        }

        if ($delay === null || $delay === 0) {
            return;
        }

        $id = DB::table('service_time_breaches')->insertGetId([
            'measurement_id' => $measurement->id, 'occurred_at' => $deadline,
            'detected_at' => now(), 'resolved_at' => $resolved ? $asOf : null, 'delay_seconds' => $delay,
        ]);
        $this->audit($measurement->id, 'breached', ['delay_seconds' => $delay, 'resolved' => $resolved]);
        if ($publish && ! $resolved && ! in_array($measurement->source, ['service_request', 'kitchen', 'bar'], true)) {
            event(new ServiceTargetBreached($measurement->public_id, $measurement->hotel_id, $measurement->outlet_id,
                $measurement->source, $id, $deadline->toDateTimeString()));
        }
    }

    public function audit(int $id, string $event, array $details, ?int $actor = null): void
    {
        DB::table('service_time_histories')->insert([
            'measurement_id' => $id, 'actor_id' => $actor, 'event' => $event,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    private function measurements(): Builder
    {
        return DB::table('service_time_measurements');
    }

    private function snapshot(array $scope, string $type, string $category, ?CarbonImmutable $start, ?CarbonImmutable $deadline, bool $sourcePolicy): array
    {
        $target = $start && ! $sourcePolicy ? $this->targets->resolve($scope, $type, $category, $start) : null;
        $seconds = $target?->duration_seconds ?? ($sourcePolicy && $deadline && $start ? Timing::elapsed($start, $deadline) : null);
        $deadline = $seconds > 0 ? ($sourcePolicy ? $deadline : $start->addSeconds($seconds)) : null;

        return [
            'target_id' => $target?->id, 'target_policy' => $deadline ? ($sourcePolicy ? 'source_deadline' : 'configured') : null,
            'target_seconds' => $deadline ? $seconds : null, 'deadline_at' => $deadline?->toDateTimeString(),
        ];
    }
}
