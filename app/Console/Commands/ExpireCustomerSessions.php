<?php

namespace App\Console\Commands;

use App\Modules\CustomerSession\Services\SessionExpirationService;
use Illuminate\Console\Command;

class ExpireCustomerSessions extends Command
{
    protected $signature = 'irp:sessions-expire';

    protected $description = 'Expire unused pending customer sessions';

    public function handle(
        SessionExpirationService $service
    ): int {
        $count = $service->expirePending();

        $this->info("Expired pending sessions: {$count}");

        return self::SUCCESS;
    }
}
