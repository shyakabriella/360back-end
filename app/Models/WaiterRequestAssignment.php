<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class WaiterRequestAssignment extends Model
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
        static::creating(function (WaiterRequestAssignment $assignment) {
            $assignment->public_id ??= (string) Str::ulid();
        });

        static::saving(function (WaiterRequestAssignment $assignment) {
            $assignment->active_slot =
                $assignment->isActive() ? 1 : null;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function customerSession(): BelongsTo
    {
        return $this->belongsTo(CustomerSession::class);
    }

    public function customerServiceRequest(): BelongsTo
    {
        return $this->belongsTo(
            CustomerServiceRequest::class
        );
    }

    public function sessionAssignment(): BelongsTo
    {
        return $this->belongsTo(
            WaiterSessionAssignment::class,
            'waiter_session_assignment_id'
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('status', 'active')
            ->whereNull('ended_at');
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && $this->ended_at === null;
    }
}
