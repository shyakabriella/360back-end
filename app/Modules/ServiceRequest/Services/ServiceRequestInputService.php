<?php

namespace App\Modules\ServiceRequest\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ServiceRequestInputService
{
    public function validate(array $data): array
    {
        $validated = Validator::make($data, [

            'request_type' => [
                'required',
                'string',
                Rule::in(
                    array_keys(
                        config('service_requests.types', [])
                    )
                ),
            ],

            'idempotency_key' => [
                'required',
                'uuid',
            ],

            'customer_note' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'priority' => ['prohibited'],

            'status' => ['prohibited'],

            'hotel_id' => ['prohibited'],

            'outlet_id' => ['prohibited'],

            'outlet_table_id' => ['prohibited'],

            'staff_note' => ['prohibited'],

            'assigned_to' => ['prohibited'],

            'customer_session_id' => ['prohibited'],

            'customer_session_participant_id' => ['prohibited'],

            'acknowledged_by' => ['prohibited'],

            'completed_by' => ['prohibited'],

            'active_slot' => ['prohibited'],

        ])->validate();

        $result = [

            'request_type' => $validated['request_type'],

            'idempotency_key' => strtolower(
                $validated['idempotency_key']
            ),

            'customer_note' => isset($validated['customer_note'])
                ? trim($validated['customer_note'])
                : null,

        ];

        if ($result['customer_note'] === '') {
            $result['customer_note'] = null;
        }

        return $result;
    }
}
