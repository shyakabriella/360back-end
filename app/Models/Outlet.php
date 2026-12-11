<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Outlet extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'slug',
        'type',
        'description',
        'phone',
        'email',
        'seating_capacity',
        'status',
        'operational_status',
        'dine_in_enabled',
        'takeaway_enabled',
        'delivery_enabled',
        'qr_ordering_enabled',
    ];

    protected function casts(): array
    {
        return [
            'seating_capacity' => 'integer',
            'dine_in_enabled' => 'boolean',
            'takeaway_enabled' => 'boolean',
            'delivery_enabled' => 'boolean',
            'qr_ordering_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Outlet $outlet) {
            $outlet->public_id ??= (string) Str::ulid();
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

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function serviceAreas(): HasMany
    {
        return $this->hasMany(OutletServiceArea::class);
    }

    public function operatingHours(): HasMany
    {
        return $this->hasMany(OutletOperatingHour::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OutletMembership::class);
    }

    public function preparationStations(): HasMany
    {
        return $this->hasMany(OutletPreparationStation::class);
    }

    public function scopeForHotel(
        Builder $query,
        int $hotelId
    ): Builder {
        return $query->where('hotel_id', $hotelId);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
