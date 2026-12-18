<?php

namespace App\Modules\ApartmentCategory\Controllers;

use App\Models\ApartmentCategory;
use App\Models\ApartmentCategoryImage;
use App\Models\Hotel;
use App\Modules\ApartmentCategory\Requests\CategoryRequest;
use App\Modules\ApartmentCategory\Resources\CategoryResource;
use App\Modules\ApartmentCategory\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController
{
    public function __construct(private CategoryService $service) {}

    public function index(Request $request, Hotel $hotel): AnonymousResourceCollection
    {
        $rules = ['search' => 'nullable|string|max:180', 'bedrooms' => 'integer|min:1|max:65535', 'is_active' => 'boolean', 'is_featured' => 'boolean', 'is_published' => 'boolean', 'deleted' => 'boolean',
            'organization_id' => ['ulid', Rule::in([$hotel->organization->public_id])], 'hotel_id' => ['ulid', Rule::in([$hotel->public_id])],
            'sort' => 'in:name,created_at,display_order', 'direction' => 'in:asc,desc', 'per_page' => 'integer|min:1|max:100', 'page' => 'integer|min:1|max:1000000'];
        if (array_diff_key($request->query(), $rules)) {
            throw ValidationException::withMessages(['query' => 'Unsupported filter.']);
        }
        $filters = validator($request->query(), $rules)->validate();
        $query = $hotel->categories()->with('images');
        if ($filters['deleted'] ?? false) {
            $query->onlyTrashed();
        }
        foreach (['bedrooms', 'is_active', 'is_featured', 'is_published'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (isset($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('category_code', 'like', $term));
        }

        return CategoryResource::collection($query->orderBy($filters['sort'] ?? 'display_order', $filters['direction'] ?? 'asc')->orderBy('id')->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function statistics(Hotel $hotel): JsonResponse
    {
        $categories = $hotel->categories();
        $total = (clone $categories)->count();
        $active = (clone $categories)->where('is_active', true)->count();
        $published = (clone $categories)->where('is_published', true)->count();

        return response()->json(['data' => ['total' => $total, 'active' => $active, 'inactive' => $total - $active, 'published' => $published, 'draft' => $total - $published, 'featured' => (clone $categories)->where('is_featured', true)->count(), 'total_photographs' => ApartmentCategoryImage::whereIn('apartment_category_id', $hotel->categories()->select('id'))->count(), 'without_photographs' => $categories->doesntHave('images')->count()]]);
    }

    public function store(CategoryRequest $request, Hotel $hotel): CategoryResource
    {
        return new CategoryResource($this->service->create($hotel, $request->user(), $request->validated()));
    }

    public function show(Hotel $hotel, ApartmentCategory $category): CategoryResource
    {
        return new CategoryResource($category);
    }

    public function update(CategoryRequest $request, Hotel $hotel, ApartmentCategory $category): CategoryResource
    {
        $category->fill($request->validated());

        return new CategoryResource($this->service->save($category, $request->user()));
    }

    public function reorder(Request $request, Hotel $hotel): JsonResponse
    {
        $data = $request->validate(['ids' => 'required|array|list|max:1000', 'ids.*' => 'required|ulid|distinct']);
        $this->service->reorder($hotel->categories(), $data['ids'], $request->user());

        return response()->json(['success' => true]);
    }

    public function transition(Request $request, Hotel $hotel, ApartmentCategory $category): CategoryResource
    {
        $action = $request->route()->getName();
        switch ($action) {
            case 'apartments.delete':
                $category->updated_by = $request->user()->id;
                $category->is_published = false;
                $category->published_at = null;
                $category->save();
                $category->delete();

                return new CategoryResource($category);
            case 'apartments.restore':$category->restore();
                break;
            case 'apartments.activate':case 'apartments.deactivate':$category->is_active = $action === 'apartments.activate';
                break;
            case 'apartments.publish':case 'apartments.unpublish':
                $category->is_published = $action === 'apartments.publish';
                $category->published_at = $category->is_published ? ($category->published_at ?? now()) : null;
                break;
            case 'apartments.feature':case 'apartments.unfeature':$category->is_featured = $action === 'apartments.feature';
                break;
            default:abort(404);
        }

        return new CategoryResource($this->service->save($category, $request->user()));
    }
}
