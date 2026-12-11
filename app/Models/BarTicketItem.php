<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BarTicketItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'disposed_quantity' => 'integer',
            'preparation_snapshot' => 'array',
            'ready_quantity' => 'integer',
            'collected_quantity' => 'integer',
            'cancelled_quantity' => 'integer',
            'modifiers_snapshot' => 'array',
            'preparation_started_at' => 'datetime',
            'ready_at' => 'datetime',
            'collected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (BarTicketItem $item) {
            $item->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function barTicket(): BelongsTo
    {
        return $this->belongsTo(BarTicket::class);
    }

    public function effectiveReadyQuantity(): int
    {
        return $this->ready_quantity - ($this->disposed_quantity ?? 0);
    }

    public function remainingPreparationQuantity(): int
    {
        return max(
            0,
            $this->quantity
                - $this->cancelled_quantity
                - $this->effectiveReadyQuantity()
        );
    }

    public function availableCollectionQuantity(): int
    {
        return max(
            0,
            $this->effectiveReadyQuantity()
                - $this->collected_quantity
        );
    }
}
