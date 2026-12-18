<?php

namespace App\Modules\ApartmentAmenity\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AmenityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource->only(['public_id', 'name', 'description', 'icon', 'display_order', 'featured', 'paid', 'currency', 'price', 'frequency']);
        if ($data['currency'] === 'RWF' && $data['price'] !== null) {
            $data['price'] = (string) (int) $data['price'];
        }
        $data['group'] = $this->group->only(['public_id', 'name', 'description', 'display_order']);
        if (! $request->routeIs('amenities.public')) {
            $data += $this->resource->only(['active', 'published']);
            $data['assignments'] = $this->assignments->map(fn ($row) => $row->only(['scope', 'target', 'included']))->all();
        }

        return $data;
    }
}
