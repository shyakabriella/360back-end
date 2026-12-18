<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApartmentCategoryImage extends Model
{
    use HasUlids;

    protected $fillable = ['alt_text', 'caption'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return ['is_cover' => 'boolean', 'is_sample' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ApartmentCategory::class, 'apartment_category_id');
    }
}
