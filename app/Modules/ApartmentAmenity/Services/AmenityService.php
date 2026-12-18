<?php

namespace App\Modules\ApartmentAmenity\Services;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\AmenityAssignment;
use App\Models\AmenityGroup;
use App\Models\AmenityHistory;
use App\Models\ApartmentAmenity;
use App\Models\ApartmentCategory;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\ApartmentAmenity\Resources\AmenityResource;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class AmenityService
{
    public function __construct(private ApartmentUnitService $units) {}

    private function scoped(Builder $query, Hotel $hotel): Builder
    {
        return $query->where('hotel_id', $hotel->id)->where('organization_id', $hotel->organization_id);
    }

    public function groups(Hotel $hotel): Builder
    {
        return $this->scoped(AmenityGroup::query(), $hotel);
    }

    public function categories(Hotel $hotel): Builder
    {
        return $this->scoped(ApartmentCategory::query(), $hotel);
    }

    public function items(Hotel $hotel): Builder
    {
        return $this->scoped(ApartmentAmenity::query(), $hotel)->with(['group', 'assignments'])->orderBy('display_order')->orderBy('name');
    }

    private function snapshot(ApartmentAmenity|AmenityGroup $item): array
    {
        if ($item instanceof AmenityGroup) {
            return $item->only(['public_id', 'name', 'description', 'display_order']);
        }

        return (new AmenityResource($item->load('group', 'assignments')))->resolve();
    }

    private function record(Hotel $hotel, User $user, string $action, ApartmentAmenity|AmenityGroup $item, ?array $before): array
    {
        $after = $this->snapshot($item);
        AmenityHistory::forceCreate(['hotel_id' => $hotel->id, 'user_id' => $user->id, 'subject' => $item->public_id, 'action' => $action, 'before' => $before, 'after' => $after]);
        ModuleOneAudit::record($user, 'amenities.'.$action, $hotel->public_id, ['subject' => $item->public_id, 'name' => $item->name]);

        return $after;
    }

    public function save(Hotel $hotel, User $actor, ?string $id, array $data, bool $group = false): array
    {
        $query = $group ? $this->groups($hotel) : $this->items($hotel);
        $item = $id ? $query->where('public_id', $id)->lockForUpdate()->firstOrFail() : $query->newModelInstance();
        $before = $id ? $this->snapshot($item) : null;
        $item->hotel_id = $hotel->id;
        $item->organization_id = $hotel->organization_id;
        foreach (['name', 'display_order', 'description'] as $key) {
            $item->$key = $data[$key] ?? null;
        }
        if (! $group) {
            $category = $this->groups($hotel)->where('public_id', $data['group_id'])->first();
            if (! $category) {
                throw ValidationException::withMessages(['group_id' => 'Choose a valid amenity category.']);
            }
            $item->amenity_group_id = $category->id;
            foreach (['icon', 'featured', 'published', 'paid'] as $key) {
                $item->$key = $data[$key];
            }
            foreach (['price', 'currency', 'frequency'] as $key) {
                $item->$key = $item->paid ? ($data[$key] ?? null) : null;
            }
        }
        $item->saveOrFail();

        return $this->record($hotel, $actor, ($group ? 'category.' : '').($id ? 'update' : 'create'), $item->refresh(), $before);
    }

    public function change(Hotel $hotel, User $actor, string $id, string $action, array $data = []): array
    {
        $item = $this->items($hotel)->where('public_id', $id)->lockForUpdate()->firstOrFail();
        $before = $this->snapshot($item);
        if ($action === 'assign') {
            $scope = $data['scope'];
            $targets = [$hotel->public_id];
            if ($scope !== 'property') {
                $query = $scope === 'category' ? $this->categories($hotel) : $this->units->query();
                $targets = $query->whereIn('public_id', $data['targets'])->pluck('public_id')->all();
                if (count($targets) !== count($data['targets'])) {
                    throw ValidationException::withMessages(['targets' => 'Choose existing targets for this property.']);
                }
            }
            if ($data['mode'] === 'inherit') {
                $item->assignments()->where('scope', $scope)->whereIn('target', $targets)->delete();
            } else {
                AmenityAssignment::upsert(array_map(fn ($target) => ['apartment_amenity_id' => $item->id, 'scope' => $scope, 'target' => $target, 'included' => $data['mode'] === 'include'], $targets), ['apartment_amenity_id', 'scope', 'target'], ['included']);
            }
        } else {
            $item->active = $action === 'activate';
            $item->saveOrFail();
        }

        return $this->record($hotel, $actor, $action, $item, $before);
    }

    public function published(Hotel $hotel, array $params): array
    {
        abort_unless($this->units->property()->is($hotel), 404);
        $unit = isset($params['unit_public_id']) ? $this->units->query()->where('operational_status', 'active')->where('public_id', $params['unit_public_id'])->firstOrFail() : null;
        $category = null;
        if ($unit || isset($params['category_public_id'])) {
            $categories = $this->categories($hotel)->where('is_active', true)->where('is_published', true);
            $category = ($unit ? $categories->whereKey($unit->apartment_category_id) : $categories->where('public_id', $params['category_public_id']))->firstOrFail();
        }

        return $this->items($hotel)->where('active', true)->where('published', true)->get()->filter(fn ($item) => $item->includedFor($category?->public_id, $unit?->public_id))->values()->all();
    }
}
