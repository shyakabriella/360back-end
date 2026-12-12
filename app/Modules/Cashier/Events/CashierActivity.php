<?php

namespace App\Modules\Cashier\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class CashierActivity implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $eventId,
        public string $action,
        public int $hotelId,
        public int $outletId,
        public string $register,
        public string $subject,
        public string $occurredAt,
    ) {}
}
