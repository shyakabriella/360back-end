<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class KitchenStationProfile extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'maximum_concurrent_tickets' => 'integer',

            'default_preparation_minutes' => 'integer',

            'acceptance_required' => 'boolean',

            'estimate_required' => 'boolean',

            'automatic_priority_enabled' => 'boolean',

            'operational_status_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (KitchenStationProfile $profile) {
            $profile->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function preparationStation(): BelongsTo
    {
        return $this->belongsTo(
            OutletPreparationStation::class,
            'preparation_station_id'
        );
    }

    public function staffAssignments(): HasMany
    {
        return $this->hasMany(
            KitchenStaffAssignment::class
        );
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'updated_by'
        );
    }

    public function scopeForHotel(
        Builder $query,
        int $hotelId
    ): Builder {
        return $query->whereHas(
            'preparationStation',
            fn ($station) => $station->where('hotel_id', $hotelId)
        );
    }

    public function scopeForOutlet(
        Builder $query,
        int $outletId
    ): Builder {
        return $query->whereHas(
            'preparationStation',
            fn ($station) => $station->where('outlet_id', $outletId)
        );
    }

    public function scopeActive(
        Builder $query
    ): Builder {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isOpen(): bool
    {
        return $this->isActive()
            && $this->operational_status === 'open';
    }

    public function canAcceptTicket(
        int $activeTickets
    ): bool {
        return $this->isOpen()
            && $activeTickets >= 0
            && $this->maximum_concurrent_tickets >= 1
            && $activeTickets <
                $this->maximum_concurrent_tickets;
    }

    public function canContinuePreparation(): bool
    {
        return $this->isActive()
            && in_array(
                $this->operational_status,
                ['open', 'busy', 'paused'],
                true
            );
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(KitchenTicket::class);
    }
}
