<?php

namespace App\Modules\ServiceRequest\Contracts;

use App\Models\CustomerServiceRequest;

interface ServiceRequestResolutionVerifier
{
    public function canComplete(
        CustomerServiceRequest $request
    ): bool;
}
