<?php

namespace App\Modules\ApartmentMaintenance\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['public_id', 'reference', 'title', 'description', 'category', 'priority', 'type', 'status', 'common_area', 'start_date', 'end_date', 'blocks_unit', 'series', 'recurrence', 'currency', 'estimated', 'materials', 'labour', 'other_cost', 'contractor', 'contact', 'completed_at', 'created_at', 'updated_at']) + [
            'unit_id' => $this->unit?->public_id, 'unit_number' => $this->unit?->unit_number,
            'staff_id' => $this->staff?->public_id, 'staff_name' => $this->staff?->user?->name,
            'block_id' => $this->block?->public_id, 'actual' => $this->resource->actual(),
            'overdue' => ! $this->resource->closed() && $this->end_date && $this->end_date <= now('Africa/Kigali')->toDateString(),
            'files' => $this->files->map(fn ($file) => $file->only(['public_id', 'name', 'kind', 'mime']))->all(),
        ];
    }
}
