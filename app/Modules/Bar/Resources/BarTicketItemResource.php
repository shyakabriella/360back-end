<?php

namespace App\Modules\Bar\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BarTicketItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'product' => $this->product_name_snapshot,
            'variant' => $this->variant_name_snapshot,
            'modifiers' => $this->modifiers_snapshot ?? [],
            'instructions' => $this->preparation_note,
            'fulfillment_method' => $this->fulfillment_method,
            'ordered_quantity' => $this->quantity,
            'ready_quantity' => $this->ready_quantity,
            'available_collection_quantity' => $this->availableCollectionQuantity(),
            'collected_quantity' => $this->collected_quantity,
            'cancelled_quantity' => $this->cancelled_quantity,
            'disposed_quantity' => $this->disposed_quantity,
            'remaining_preparation_quantity' => $this->remainingPreparationQuantity(),
            'status' => $this->status,
        ];
    }
}
