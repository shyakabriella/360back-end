<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerSessionHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'performed_by',
        'actor_type',
        'event',
        'previous_status',
        'new_status',
        'reason',
    ];

    public function customerSession(): BelongsTo
    {
        return $this->belongsTo(CustomerSession::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }
}
