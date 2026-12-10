<?php

namespace App\Modules\Department\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DepartmentTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'code' => $this->code,
            'slug' => $this->slug,
            'category' => $this->category,
            'description' => $this->description,
            'sort_order' => $this->sort_order,
        ];
    }
}
