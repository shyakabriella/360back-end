<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApartmentStay extends Model
{
    use HasUlids;

    protected $hidden = ['identity', 'document', 'companions', 'registration', 'charges', 'inspection'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['identity' => 'encrypted:array', 'document' => 'encrypted:array', 'companions' => 'encrypted:array', 'registration' => 'encrypted:array', 'charges' => 'encrypted:array', 'inspection' => 'encrypted:array', 'extensions' => 'array', 'arrived_at' => 'immutable_datetime', 'expected_at' => 'immutable_datetime', 'departed_at' => 'immutable_datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class, 'reservation_unit_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(StayEvent::class);
    }
}
