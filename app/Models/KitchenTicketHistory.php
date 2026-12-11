<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenTicketHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'performed_by',
        'actor_type',
        'event',
        'previous_status',
        'new_status',
        'details',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    public function kitchenTicket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }
}
