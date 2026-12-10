<?php

namespace App\Modules\Department\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DepartmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name' => $this->name,
            'code' => $this->code,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status,
            'sort_order' => $this->sort_order,

            'parent' => $this->whenLoaded(
                'parent',
                fn () => [
                    'public_id' => $this->parent->public_id,
                    'name' => $this->parent->name,
                    'code' => $this->parent->code,
                ]
            ),

            'members_count' => $this->whenCounted('memberships'),

            'managers_count' => $this->whenCounted('managers'),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
