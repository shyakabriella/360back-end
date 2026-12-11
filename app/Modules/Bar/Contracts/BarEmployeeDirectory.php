<?php

namespace App\Modules\Bar\Contracts;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;

interface BarEmployeeDirectory
{
    /** Resolve the employee's public identifier within the requested tenant and outlet. */
    public function find(Hotel $hotel, Outlet $outlet, string $publicId): ?User;
}
