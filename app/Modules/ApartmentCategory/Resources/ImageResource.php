<?php

namespace App\Modules\ApartmentCategory\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource->only(['public_id', 'alt_text', 'caption', 'width', 'height', 'display_order']);
        $data['is_cover'] = (bool) $this->is_cover;
        $data['url'] = $request->routeIs('apartments.public.*') ? route('apartments.media', ['hotel' => $request->route('hotel')->public_id, 'photo' => $this->public_id]) : route('apartments.file', ['hotel' => $request->route('hotel')->public_id, 'category' => $this->category->public_id, 'image' => $this->public_id]);
        if (! $request->routeIs('apartments.public.*')) {
            $data += $this->resource->only(['mime_type', 'file_size', 'original_filename', 'is_sample']);
        }

        return $data;
    }
}
