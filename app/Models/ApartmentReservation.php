<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApartmentReservation extends Model
{
    use HasUlids;

    public const SOURCES = 'direct,website,walk_in,telephone,whatsapp,booking_com,airbnb,travel_agency,other';

    public const STAY_STATUSES = ['checked_in', 'checked_out'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['guest_snapshot' => 'encrypted:array', 'special_requests' => 'encrypted', 'internal_notes' => 'encrypted', 'override_reason' => 'encrypted', 'hold_until' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime', 'total_minor' => 'integer', 'calculated_minor' => 'integer'];
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(ReservationGuest::class, 'reservation_guest_id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(ReservationUnit::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ReservationHistory::class);
    }

    public function expired(): bool
    {
        return $this->status === 'pending' && $this->hold_until->lte(now());
    }
}
