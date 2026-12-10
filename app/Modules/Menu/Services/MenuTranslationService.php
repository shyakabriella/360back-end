<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItemVariant;
use App\Models\MenuModifier;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MenuTranslationService
{
    public function __construct(
        private MenuService $menus
    ) {}

    public function language(string $language): string
    {
        return array_key_exists(
            $language,
            config('menu_content.languages', [])
        )
            ? $language
            : config('menu_content.default_language', 'en');
    }

    public function localized(
        Model $model,
        string $field,
        string $language
    ): ?string {
        if (! in_array($field, ['name', 'description'], true)) {
            throw new \InvalidArgumentException(
                'Unsupported translation field.'
            );
        }

        $language = $this->language($language);

        $value = data_get(
            $model->translations ?? [],
            $language.'.'.$field
        );

        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        return $model->getAttribute($field);
    }

    public function normalize(
        array $data,
        bool $supportsDescription = true
    ): array {
        $rules = [
            'language' => [
                'required',
                Rule::in(
                    array_keys(config('menu_content.languages'))
                ),
            ],
            'name' => [
                'required', 'string', 'max:150',
            ],
        ];

        $rules['description'] = $supportsDescription
            ? ['nullable', 'string', 'max:5000']
            : ['prohibited'];

        return Validator::make(
            $data,
            $rules
        )->validate();
    }

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        string $type,
        string $publicId,
        array $data
    ): Model {
        Validator::make([
            'type' => $type,
            'public_id' => $publicId,
        ], [
            'type' => [
                'required',
                'in:menu,category,item,variant,modifier_group,modifier',
            ],
            'public_id' => ['required', 'ulid'],
        ])->validate();

        $data = $this->normalize(
            $data,
            in_array(
                $type,
                ['menu', 'category', 'item'],
                true
            )
        );

        return DB::transaction(function () use (
            $hotel, $outlet, $menu,
            $type, $publicId, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $record = match ($type) {
                'menu' => $menu->public_id === $publicId
                    ? $menu
                    : abort(404),

                'category' => $menu->categories()
                    ->where('public_id', $publicId)
                    ->lockForUpdate()
                    ->firstOrFail(),

                'item' => $menu->items()
                    ->where('public_id', $publicId)
                    ->lockForUpdate()
                    ->firstOrFail(),

                'modifier_group' => $menu->modifierGroups()
                    ->where('public_id', $publicId)
                    ->lockForUpdate()
                    ->firstOrFail(),

                'variant' => MenuItemVariant::query()
                    ->where('public_id', $publicId)
                    ->whereHas('menuItem', fn ($query) => $query->where('menu_id', $menu->id)
                        ->where('hotel_id', $hotel->id)
                        ->where('outlet_id', $outlet->id)
                    )
                    ->lockForUpdate()
                    ->firstOrFail(),

                'modifier' => MenuModifier::query()
                    ->where('public_id', $publicId)
                    ->whereHas('group', fn ($query) => $query->where('menu_id', $menu->id)
                    )
                    ->lockForUpdate()
                    ->firstOrFail(),
            };

            $translations = $record->translations ?? [];

            $language = $data['language'];

            $translation = [
                'name' => $data['name'],
            ];

            if (array_key_exists('description', $data)) {
                $translation['description'] =
                    $data['description'];
            }

            $translations[$language] = $translation;

            $record->forceFill([
                'translations' => $translations,
            ])->save();

            return $record->fresh();
        });
    }
}
