<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AmenityAssignment extends Model
{
    protected function casts(): array
    {
        return ['included' => 'boolean'];
    }

    public function amenity(): BelongsTo
    {
        return $this->belongsTo(ApartmentAmenity::class, 'apartment_amenity_id');
    }
}
