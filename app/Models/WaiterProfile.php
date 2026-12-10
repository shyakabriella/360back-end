<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WaiterProfile extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'maximum_tables' => 'integer',
            'automatic_assignment_enabled' => 'boolean',
            'availability_changed_at' => 'datetime',
            'last_assigned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (WaiterProfile $profile) {
            $profile->public_id ??= (string) Str::ulid();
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tableAssignments(): HasMany
    {
        return $this->hasMany(
            WaiterTableAssignment::class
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

    public function scopeAvailable(
        Builder $query
    ): Builder {
        return $query
            ->where('status', 'active')
            ->where('availability_status', 'available');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isAvailable(): bool
    {
        return $this->isActive()
            && $this->availability_status === 'available';
    }

    public function canReceiveNewTable(
        int $assignedTables
    ): bool {
        return $assignedTables >= 0
            && $this->isAvailable()
            && $this->maximum_tables >= 1
            && $assignedTables < $this->maximum_tables;
    }

    public function sessionAssignments(): HasMany
    {
        return $this->hasMany(
            WaiterSessionAssignment::class
        );
    }
}
