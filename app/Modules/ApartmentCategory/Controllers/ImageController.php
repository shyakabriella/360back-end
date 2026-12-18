<?php

namespace App\Modules\ApartmentCategory\Controllers;

use App\Models\ApartmentCategory;
use App\Models\ApartmentCategoryImage;
use App\Models\Hotel;
use App\Modules\ApartmentCategory\Resources\ImageResource;
use App\Modules\ApartmentCategory\Services\CategoryService;
use App\Modules\ApartmentCategory\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImageController
{
    public function __construct(private ImageService $images, private CategoryService $categories) {}

    public function index(Hotel $hotel, ApartmentCategory $category): AnonymousResourceCollection
    {
        return ImageResource::collection($category->images()->get());
    }

    public function stream(Hotel $hotel, ApartmentCategory $category, ApartmentCategoryImage $image): StreamedResponse
    {
        return $this->images->stream($image);
    }

    public function mutate(Request $request, Hotel $hotel, ApartmentCategory $category, ?ApartmentCategoryImage $image = null): AnonymousResourceCollection
    {
        switch ($request->route()->getName()) {
            case 'apartments.upload':
                $data = $request->validate(['images' => 'required|array|list|min:1|max:10', 'images.*' => 'required|file']);
                foreach ($data['images'] as $file) {
                    $this->images->add($category, $file, $request->user());
                }
                break;
            case 'apartments.image-order':
                $data = $request->validate(['ids' => 'required|array|list|max:1000', 'ids.*' => 'required|ulid|distinct']);
                $this->categories->reorder($category->images(), $data['ids']);
                break;
            case 'apartments.cover':
                if ($image->is_cover) {
                    break;
                }
                $category->images()->where('is_cover', true)->update(['is_cover' => null]);
                $image->is_cover = true;
                $image->save();
                break;
            case 'apartments.metadata':
                $image->update($request->validate(['alt_text' => 'nullable|string|max:255', 'caption' => 'nullable|string|max:500']));
                break;
            case 'apartments.remove':$this->images->remove($category, $image);
                break;
            default:abort(404);
        }
        $category->updated_by = $request->user()->id;
        $category->touch();

        return $this->index($hotel, $category);
    }
}
