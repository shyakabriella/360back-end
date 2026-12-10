<?php

namespace App\Modules\QrCode\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TableQrCodeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'version' => $this->version,
            'status' => $this->status,
            'is_active' => $this->isActive(),
            'generated_at' => $this->generated_at,
            'revoked_at' => $this->revoked_at,

            'table' => $this->whenLoaded(
                'outletTable',
                fn () => [
                    'public_id' => $this->outletTable->public_id,
                    'name' => $this->outletTable->name,
                    'code' => $this->outletTable->code,
                ]
            ),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
