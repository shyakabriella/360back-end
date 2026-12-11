<?php

namespace App\Modules\Bar\Contracts;

use App\Models\BarStationProfile;

interface BarOrderObligationVerifier
{
    /**
     * Count authoritative confirmed obligations missing a local ticket.
     * Coordinate with order confirmation in the caller's transaction.
     */
    public function unimportedCount(BarStationProfile $profile): int;
}
