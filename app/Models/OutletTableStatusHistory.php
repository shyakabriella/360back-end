<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutletTableStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'changed_by',
        'previous_status',
        'new_status',
        'change_type',
        'reason',
    ];

    public function outletTable(): BelongsTo
    {
        return $this->belongsTo(OutletTable::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'changed_by'
        );
    }
}
