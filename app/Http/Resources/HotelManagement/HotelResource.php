<?php

namespace App\Http\Resources\HotelManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HotelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'code' => $this->code,
            'business_type' => $this->business_type,
            'email' => $this->email,
            'phone' => $this->phone,
            'website' => $this->website,
            'logo_url' => $this->logo_url,
            'country' => $this->country,
            'province' => $this->province,
            'district' => $this->district,
            'sector' => $this->sector,
            'address' => $this->address,
            'description' => $this->description,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
            'organization' => $this->organization->public_id,
        ];
    }
}
