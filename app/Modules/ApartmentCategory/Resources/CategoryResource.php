<?php

namespace App\Modules\ApartmentCategory\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource->only(['public_id', 'name', 'slug', 'description', 'short_description', 'bedrooms', 'bathrooms', 'living_rooms', 'kitchens', 'balconies', 'max_guests', 'max_adults', 'max_children', 'size_sqm', 'floor_description', 'bed_configuration', 'is_featured', 'display_order', 'seo_title', 'seo_description']);
        $gallery = ImageResource::collection($this->images)->resolve($request);
        $data['gallery'] = $gallery;
        $data['images'] = array_column($gallery, 'url');
        $data['cover_image_url'] = collect($gallery)->firstWhere('is_cover', true)['url'] ?? null;
        if (! $request->routeIs('apartments.public.*')) {
            $data += $this->resource->only(['category_code', 'is_active', 'is_published', 'published_at', 'created_at', 'updated_at', 'deleted_at']);
            $data['hotel_id'] = $request->route('hotel')->public_id;
            $data['organization_id'] = $request->route('hotel')->organization->public_id;
        }

        return $data;
    }
}
