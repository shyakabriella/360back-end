<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ApartmentCategory extends Model
{
    use HasUlids,SoftDeletes;

    protected $guarded = ['id', 'public_id', 'organization_id', 'hotel_id', 'created_by', 'updated_by', 'category_code', 'deleted_at', 'is_published', 'published_at'];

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
        return ['is_active' => 'boolean', 'is_published' => 'boolean', 'is_featured' => 'boolean', 'published_at' => 'datetime', 'size_sqm' => 'decimal:2'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ApartmentCategoryImage::class)->chaperone('category')->orderBy('display_order')->orderBy('id');
    }
}
