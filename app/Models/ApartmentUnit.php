<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ApartmentUnit extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'unit_number',
        'name',
        'building',
        'floor',
        'max_guests',
        'size_sqm',
        'furnishing',
        'description',
        'internal_notes',
        'display_order',
    ];

    protected $hidden = [
        'internal_notes',
    ];

    protected function casts(): array
    {
        return [
            'max_guests' => 'integer',
            'size_sqm' => 'decimal:2',
            'display_order' => 'integer',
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

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(
            ApartmentCategory::class,
            'apartment_category_id'
        );
    }

    public function histories(): HasMany
    {
        return $this->hasMany(
            ApartmentUnitHistory::class,
            'apartment_unit_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'updated_by'
        );
    }

    public function isActive(): bool
    {
        return $this->operational_status === 'active'
            && ! $this->trashed();
    }

    public function isUnderMaintenance(): bool
    {
        return $this->operational_status === 'maintenance';
    }
}
