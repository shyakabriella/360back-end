<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CustomerSession extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'active_slot',
    ];

    protected function casts(): array
    {
        return [
            'guest_count' => 'integer',
            'active_slot' => 'integer',
            'qr_version' => 'integer',
            'requested_at' => 'datetime',
            'request_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'payment_requested_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CustomerSession $session) {
            $session->public_id ??= (string) Str::ulid();
        });

        static::saving(function (CustomerSession $session) {
            $session->active_slot = $session->isLive()
                ? 1
                : null;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function outletTable(): BelongsTo
    {
        return $this->belongsTo(OutletTable::class);
    }

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(
            TableQrCode::class,
            'table_qr_code_id'
        );
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(
            CustomerSessionParticipant::class
        );
    }

    public function histories(): HasMany
    {
        return $this->hasMany(
            CustomerSessionHistory::class
        );
    }

    public function scopeForHotel(
        Builder $query,
        int $hotelId
    ): Builder {
        return $query->where('hotel_id', $hotelId);
    }

    public function scopeForOutlet(
        Builder $query,
        int $outletId
    ): Builder {
        return $query->where('outlet_id', $outletId);
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn(
            'status',
            config('customer_sessions.live_statuses', [])
        );
    }

    public function isLive(): bool
    {
        return in_array(
            $this->status,
            config('customer_sessions.live_statuses', []),
            true
        );
    }

    public function isTerminal(): bool
    {
        return in_array(
            $this->status,
            config('customer_sessions.terminal_statuses', []),
            true
        );
    }

    public function isPendingExpired(): bool
    {
        return $this->status === 'pending'
            && $this->request_expires_at !== null
            && $this->request_expires_at->lessThanOrEqualTo(now());
    }
}
