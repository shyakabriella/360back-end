<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApartmentRate extends Model
{
    use HasUlids;

    public const PERIODS = 'nightly,weekly,monthly,yearly';

    public const DISCOUNTS = ['promotion', 'extended'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['active' => 'boolean', 'amount_minor' => 'integer', 'minimum_nights' => 'integer'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ApartmentUnit::class, 'apartment_unit_id')->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ApartmentCategory::class, 'apartment_category_id')->withTrashed();
    }

    public function discount(): bool
    {
        return in_array($this->kind, self::DISCOUNTS, true);
    }
}
