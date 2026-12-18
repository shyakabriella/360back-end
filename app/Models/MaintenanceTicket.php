<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaintenanceTicket extends Model
{
    use HasUlids;

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['blocks_unit' => 'boolean', 'estimated' => 'decimal:2', 'materials' => 'decimal:2', 'labour' => 'decimal:2', 'other_cost' => 'decimal:2', 'completed_at' => 'datetime'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ApartmentUnit::class, 'apartment_unit_id')->withTrashed();
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(HotelMembership::class, 'hotel_membership_id');
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(ApartmentAvailabilityBlock::class, 'availability_block_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(MaintenanceFile::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(MaintenanceHistory::class);
    }

    public function closed(): bool
    {
        return in_array($this->status, ['completed', 'cancelled'], true);
    }

    public function actual(): ?string
    {
        $amounts = array_filter([$this->materials, $this->labour, $this->other_cost], fn ($v) => $v !== null);
        if (! $amounts) {
            return null;
        }
        $cents = array_sum(array_map(fn ($v) => (int) str_replace('.', '', $v), $amounts));

        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
