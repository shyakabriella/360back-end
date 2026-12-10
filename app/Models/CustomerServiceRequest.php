<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CustomerServiceRequest extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'active_slot',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'active_slot' => 'integer',
            'requested_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rejected_at' => 'datetime',
            'escalated_at' => 'datetime',
            'response_due_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CustomerServiceRequest $request) {
            $request->public_id ??= (string) Str::ulid();
        });

        static::saving(function (CustomerServiceRequest $request) {
            $request->active_slot = $request->isActive()
                ? 1
                : null;
        });
    }

    public function fillForHistory(array $attributes): void
    {
        if (! $this->forceFill($attributes)->save()) {
            throw new \RuntimeException('Service request was not saved.');
        }
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function customerSession(): BelongsTo
    {
        return $this->belongsTo(CustomerSession::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(
            CustomerSessionParticipant::class,
            'customer_session_participant_id'
        );
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'acknowledged_by'
        );
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'completed_by'
        );
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'closed_by'
        );
    }

    public function histories(): HasMany
    {
        return $this->hasMany(
            CustomerServiceRequestHistory::class
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn(
            'status',
            config('service_requests.active_statuses', [])
        );
    }

    public function scopeForHotel(
        Builder $query,
        int $hotelId
    ): Builder {
        return $query->whereHas(
            'customerSession',
            fn ($session) => $session->where('hotel_id', $hotelId)
        );
    }

    public function scopeForOutlet(
        Builder $query,
        int $outletId
    ): Builder {
        return $query->whereHas(
            'customerSession',
            fn ($session) => $session->where('outlet_id', $outletId)
        );
    }

    public function isActive(): bool
    {
        return in_array(
            $this->status,
            config('service_requests.active_statuses', []),
            true
        );
    }

    public function isTerminal(): bool
    {
        return in_array(
            $this->status,
            config('service_requests.terminal_statuses', []),
            true
        );
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending'
            && $this->response_due_at !== null
            && $this->response_due_at->lessThanOrEqualTo(now());
    }

    public function responseTimeSeconds(): ?int
    {
        if (
            ! $this->requested_at ||
            ! $this->acknowledged_at ||
            $this->acknowledged_at->lessThan(
                $this->requested_at
            )
        ) {
            return null;
        }

        return (int) $this->requested_at
            ->diffInSeconds($this->acknowledged_at);
    }
}
