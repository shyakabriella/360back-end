<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApartmentAmenity extends Model
{
    use HasUlids;

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['active' => 'boolean', 'featured' => 'boolean', 'published' => 'boolean', 'paid' => 'boolean', 'price' => 'decimal:2'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AmenityGroup::class, 'amenity_group_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AmenityAssignment::class);
    }

    public function includedFor(?string $category, ?string $unit): bool
    {
        foreach (['unit' => $unit, 'category' => $category, 'property' => true] as $scope => $id) {
            if (! $id) {
                continue;
            }
            $match = $this->assignments->first(fn ($row) => $row->scope === $scope && ($scope === 'property' || $row->target === $id));
            if ($match) {
                return $match->included;
            }
        }

        return false;
    }
}
