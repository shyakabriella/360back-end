<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarTicketHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'operation_id',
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

    public function barTicket(): BelongsTo
    {
        return $this->belongsTo(BarTicket::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }
}
