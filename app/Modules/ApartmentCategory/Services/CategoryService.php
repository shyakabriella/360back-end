<?php

namespace App\Modules\ApartmentCategory\Services;

use App\Models\ApartmentCategory;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    /** All writers hold the hotel lock, including imports. Archived codes stay reserved. */
    public function create(Hotel $hotel, User $actor, array $data): ApartmentCategory
    {
        $category = new ApartmentCategory($data);
        $category->forceFill(['organization_id' => $hotel->organization_id, 'hotel_id' => $hotel->id, 'created_by' => $actor->id,
            'category_code' => sprintf('APT-%03d', $hotel->categories()->withTrashed()->count() + 1),
            'display_order' => 1 + $hotel->categories()->withTrashed()->max('display_order')]);

        return $this->save($category, $actor);
    }

    public function save(ApartmentCategory $category, User $actor): ApartmentCategory
    {
        foreach (['max_children', 'max_adults'] as $field) {
            if ($category->max_guests !== null && $category->max_guests < $category->$field) {
                throw ValidationException::withMessages([$field => 'Limit exceeds maximum guests.']);
            }
        }
        if ($category->is_published) {
            $cover = $category->images()->where('is_cover', true)->first();
            if (! $category->name || ! $category->slug || ! $category->bedrooms || mb_strlen(trim(strip_tags((string) $category->description))) < 20 || ! $cover || ! Storage::disk($cover->disk)->exists($cover->image_path) || $category->images()->where('is_sample', true)->exists()) {
                throw ValidationException::withMessages(['publication' => 'Provide a name, slug, bedrooms, a description of at least 20 characters and a cover photo. Remove all sample photos first.']);
            }
        }
        $category->updated_by = $actor->id;
        $category->save();

        return $category->refresh();
    }

    public function reorder(HasMany $relation, array $ids, ?User $actor = null): void
    {
        $rows = $relation->get()->keyBy('public_id');
        if (count($ids) !== $rows->count() || array_diff($ids, $rows->keys()->all())) {
            throw ValidationException::withMessages(['ids' => 'Supply every current identifier exactly once.']);
        }
        foreach ($ids as $i => $id) {
            $row = $rows[$id];
            $row->display_order = $i + 1;
            if ($actor) {
                $row->updated_by = $actor->id;
            }
            $row->save();
        }
    }
}
