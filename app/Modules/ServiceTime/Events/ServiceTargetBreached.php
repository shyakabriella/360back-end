<?php

namespace App\Modules\ServiceTime\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class ServiceTargetBreached implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $measurementPublicId,
        public int $hotelId,
        public int $outletId,
        public string $source,
        public int $breachId,
        public string $deadline,
    ) {}
}
