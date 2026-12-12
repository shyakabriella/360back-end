<?php

namespace App\Modules\ServiceTime\Resources;

use App\Modules\ServiceTime\Services\Timing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MeasurementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $start = Timing::instant($this->started_at);
        $deadline = Timing::instant($this->deadline_at);
        $now = Timing::instant(now());
        $running = $this->status === 'running';
        $elapsed = $running && $start ? Timing::elapsed($start, $now) : $this->gross_seconds;

        return [
            'id' => $this->public_id,
            'source' => $this->source,
            'subject_id' => $this->subject_public_id,
            'type' => $this->measurement_type,
            'category' => $this->category,
            'status' => $this->status,
            'data_quality' => $this->data_quality,
            'started_at' => $start?->toIso8601String(),
            'ended_at' => Timing::instant($this->ended_at)?->toIso8601String(),
            'deadline_at' => $deadline?->toIso8601String(),
            'target_version' => $this->target_version ?? null,
            'target_policy' => $this->target_policy,
            'target_seconds' => $this->target_seconds,
            'estimate_seconds' => $this->estimate_seconds,
            'gross_seconds' => $elapsed,
            'net_seconds' => $running ? $elapsed : $this->net_seconds,
            'paused_seconds' => $this->paused_seconds,
            'delay_seconds' => $running && $elapsed !== null ? Timing::delay($elapsed, $this->target_seconds) : $this->delay_seconds,
            'remaining_seconds' => $running && $deadline ? max(0, $deadline->getTimestamp() - $now->getTimestamp()) : null,
            'terminal_reason' => $this->terminal_reason,
        ];
    }
}
