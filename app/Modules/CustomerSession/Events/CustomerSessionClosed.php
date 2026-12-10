<?php

namespace App\Modules\CustomerSession\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class CustomerSessionClosed implements ShouldDispatchAfterCommit
{
    public function __construct(public int $sessionId) {}
}
