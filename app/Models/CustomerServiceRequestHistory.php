<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerServiceRequestHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'performed_by',
        'customer_session_participant_id',
        'actor_type',
        'event',
        'previous_status',
        'new_status',
        'reason',
    ];

    public function customerServiceRequest(): BelongsTo
    {
        return $this->belongsTo(
            CustomerServiceRequest::class
        );
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(
            CustomerSessionParticipant::class,
            'customer_session_participant_id'
        );
    }
}
