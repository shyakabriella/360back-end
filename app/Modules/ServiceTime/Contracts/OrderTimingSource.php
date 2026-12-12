<?php

namespace App\Modules\ServiceTime\Contracts;

use App\Modules\ServiceTime\Services\MeasurementRecorder;

interface OrderTimingSource
{
    /**
     * Project from the canonical order history and its tenant-scoped subject.
     * Implementations must distinguish collection from verified customer delivery.
     */
    public function project(int $historyId, MeasurementRecorder $recorder): void;
}
