<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class BarTicket extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'estimated_preparation_minutes' => 'integer',
            'received_at' => 'datetime',
            'accepted_at' => 'datetime',
            'preparation_started_at' => 'datetime',
            'estimated_ready_at' => 'datetime',
            'original_estimate_minutes' => 'integer',
            'original_estimated_ready_at' => 'datetime',
            'ready_at' => 'datetime',
            'collected_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BarTicket $ticket) {
            $ticket->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function barStationProfile(): BelongsTo
    {
        return $this->belongsTo(
            BarStationProfile::class
        );
    }

    public function items(): HasMany
    {
        return $this->hasMany(BarTicketItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(BarTicketHistory::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'assigned_to'
        );
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereIn('status', [
            'pending',
            'accepted',
            'preparing',
            'partially_ready',
            'ready',
        ]);
    }

    public function scopeActivePreparation(Builder $query): Builder
    {
        return $query->whereIn('status', [
            'accepted',
            'preparing',
            'partially_ready',
        ]);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            'collected',
            'cancelled',
            'rejected',
        ], true);
    }

    public function isDelayed(): bool
    {
        return in_array($this->status, [
            'accepted',
            'preparing',
            'partially_ready',
        ], true)
            && ($this->estimated_ready_at?->isPast() || $this->original_estimated_ready_at?->isPast());
    }
}
