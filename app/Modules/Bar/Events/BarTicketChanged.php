<?php

namespace App\Modules\Bar\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class BarTicketChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $operationId,
        public string $type,
        public string $hotelPublicId,
        public string $outletPublicId,
        public string $stationPublicId,
        public string $ticketPublicId,
        public string $orderPublicId,
    ) {}
}
