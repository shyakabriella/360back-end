<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReservationUnit extends Model
{
    protected function casts(): array
    {
        return ['quote' => 'array'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ApartmentUnit::class, 'apartment_unit_id')->withTrashed();
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(ApartmentReservation::class, 'apartment_reservation_id');
    }

    public function stay(): HasOne
    {
        return $this->hasOne(ApartmentStay::class);
    }

    public static function occupied(int $hotel, string $start, string $end, ?int $except = null): Builder
    {
        return self::query()->join('apartment_reservations as booking', 'booking.id', '=', 'reservation_units.apartment_reservation_id')
            ->leftJoin('apartment_stays as visit', 'visit.reservation_unit_id', '=', 'reservation_units.id')
            ->whereNull('visit.departed_at')
            ->where('booking.hotel_id', $hotel)
            ->whereRaw('COALESCE(visit.start_date,booking.start_date) < ?', [$end])
            ->whereRaw('COALESCE(visit.end_date,booking.end_date) > ?', [$start])
            ->when($except, fn ($q) => $q->where('booking.id', '!=', $except))
            ->where(fn ($q) => $q->whereIn('booking.status', ['confirmed', 'checked_in'])->orWhere(fn ($pending) => $pending->where('booking.status', 'pending')->where('booking.hold_until', '>', now())));
    }
}
