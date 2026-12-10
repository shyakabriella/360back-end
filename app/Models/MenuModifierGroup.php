<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class MenuModifierGroup extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'minimum_selections' => 'integer',
            'maximum_selections' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MenuModifierGroup $group) {
            $group->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(MenuModifier::class);
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(
            MenuItem::class,
            'menu_item_modifier_groups'
        )->withPivot('menu_id', 'sort_order')
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && ! $this->trashed();
    }
}
