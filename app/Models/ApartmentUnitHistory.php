<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApartmentUnitHistory extends Model
{
    use HasUlids;

    protected $fillable = [
        'action',
        'previous_status',
        'new_status',
        'changes',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(
            ApartmentUnit::class,
            'apartment_unit_id'
        )->withTrashed();
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }
}
