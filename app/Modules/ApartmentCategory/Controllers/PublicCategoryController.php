<?php

namespace App\Modules\ApartmentCategory\Controllers;

use App\Models\Hotel;
use App\Modules\ApartmentCategory\Resources\CategoryResource;
use App\Modules\ApartmentCategory\Services\ImageService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicCategoryController
{
    private function visible(Hotel $hotel): HasMany
    {
        abort_unless($hotel->status === 'active' && $hotel->organization->status === 'active', 404);

        return $hotel->categories()->where('organization_id', $hotel->organization_id)->where('is_active', true)->where('is_published', true)->with('images')->orderBy('display_order')->orderBy('id');
    }

    public function index(Request $request, Hotel $hotel): AnonymousResourceCollection
    {
        $query = $this->visible($hotel);
        if ($request->routeIs('apartments.public.featured')) {
            $query->where('is_featured', true);
        }

        return CategoryResource::collection($query->get());
    }

    public function show(Hotel $hotel, string $slug): CategoryResource
    {
        return new CategoryResource($this->visible($hotel)->where('slug', $slug)->firstOrFail());
    }

    public function media(Hotel $hotel, string $photo, ImageService $images): StreamedResponse
    {
        $category = $this->visible($hotel)->whereHas('images', fn ($q) => $q->where('public_id', $photo))->firstOrFail();

        return $images->stream($category->images()->where('public_id', $photo)->where('is_sample', false)->firstOrFail());
    }
}
