<?php

namespace App\Modules\ServiceRequest\Contracts;

use App\Models\CustomerServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

interface ServiceRequestAssignmentVerifier
{
    /**
     * Check current employee membership and an active assignment for the request’s hotel, outlet, and table.
     * Mutation callers hold the request and session locks so assignments can be checked again before writing.
     */
    public function canManage(
        User $user,
        CustomerServiceRequest $request
    ): bool;

    /**
     * Apply current membership and assignment constraints using the same rules as canManage().
     */
    public function restrictVisibleRequests(
        Builder $query,
        User $user
    ): Builder;
}
