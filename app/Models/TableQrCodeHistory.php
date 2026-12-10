<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TableQrCodeHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'performed_by',
        'action',
        'version',
        'reason',
    ];

    public function qrCode(): BelongsTo
    {
        return $this->belongsTo(
            TableQrCode::class,
            'table_qr_code_id'
        );
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }
}
