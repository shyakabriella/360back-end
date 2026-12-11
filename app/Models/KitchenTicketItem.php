<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class KitchenTicketItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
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
        static::creating(function (KitchenTicketItem $item) {
            $item->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function kitchenTicket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class);
    }

    public function remainingPreparationQuantity(): int
    {
        return max(
            0,
            $this->quantity
                - $this->cancelled_quantity
                - $this->ready_quantity
        );
    }

    public function availableCollectionQuantity(): int
    {
        return max(
            0,
            $this->ready_quantity
                - $this->collected_quantity
        );
    }
}
