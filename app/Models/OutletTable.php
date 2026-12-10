<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class OutletTable extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'capacity',
        'shape',
        'qr_ordering_enabled',
        'sort_order',
        'position_x',
        'position_y',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'qr_ordering_enabled' => 'boolean',
            'sort_order' => 'integer',
            'position_x' => 'integer',
            'position_y' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (OutletTable $table) {
            $table->public_id ??= (string) Str::ulid();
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

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(
            OutletServiceArea::class,
            'service_area_id'
        );
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(
            OutletTableStatusHistory::class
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

    public function scopeActive(
        Builder $query
    ): Builder {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isAvailable(): bool
    {
        return $this->isActive()
            && $this->service_status === 'available';
    }
}
