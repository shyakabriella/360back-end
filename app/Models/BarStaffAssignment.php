<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BarStaffAssignment extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['active_slot'];

    protected function casts(): array
    {
        return [
            'active_slot' => 'integer',

            'assigned_at' => 'datetime',

            'ended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BarStaffAssignment $assignment) {
            $assignment->public_id ??= (string) Str::ulid();
        });

        static::saving(function (BarStaffAssignment $assignment) {
            $assignment->active_slot =
                $assignment->isActive() ? 1 : null;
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'assigned_by'
        );
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'ended_by'
        );
    }

    public function scopeActive(
        Builder $query
    ): Builder {
        return $query
            ->where('status', 'active')
            ->whereNull('ended_at');
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && $this->ended_at === null;
    }

    public function isManager(): bool
    {
        return $this->isActive()
            && $this->assignment_role === 'bar_manager';
    }

    public function canPrepareBeverages(): bool
    {
        return $this->isActive()
            && in_array(
                $this->assignment_role,
                config('bar.preparation_roles', []),
                true
            );
    }
}
