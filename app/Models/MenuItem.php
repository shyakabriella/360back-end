<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class MenuItem extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'price' => 'decimal:2',
            'is_featured' => 'boolean',
            'is_vegetarian' => 'boolean',
            'is_vegan' => 'boolean',
            'contains_alcohol' => 'boolean',
            'allergens' => 'array',
            'preparation_minutes' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MenuItem $item) {
            $item->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(
            MenuCategory::class,
            'menu_category_id'
        );
    }

    public function preparationStation(): BelongsTo
    {
        return $this->belongsTo(
            OutletPreparationStation::class,
            'preparation_station_id'
        );
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class);
    }

    public function scopeForHotel(
        Builder $query,
        int $hotelId
    ): Builder {
        return $query->where('hotel_id', $hotelId);
    }

    public function scopeForOutlet(
        Builder $query,
        int $outletId
    ): Builder {
        return $query->where('outlet_id', $outletId);
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && ! $this->trashed();
    }

    public function isAvailable(): bool
    {
        return $this->isActive()
            && $this->availability_status === 'available';
    }

    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(
            MenuModifierGroup::class,
            'menu_item_modifier_groups'
        )->withPivot('menu_id', 'sort_order')
            ->withTimestamps();
    }

    public function images(): HasMany
    {
        return $this->hasMany(MenuItemImage::class);
    }

    public function priceHistories(): HasMany
    {
        return $this->hasMany(MenuPriceHistory::class);
    }
}
