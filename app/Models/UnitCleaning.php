<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitCleaning extends Model
{
    use HasUlids;

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ApartmentUnit::class, 'apartment_unit_id')->withTrashed();
    }
}
