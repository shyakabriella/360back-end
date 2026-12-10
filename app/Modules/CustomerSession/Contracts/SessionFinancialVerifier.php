<?php

namespace App\Modules\CustomerSession\Contracts;

use App\Models\CustomerSession;

interface SessionFinancialVerifier
{
    public function canComplete(
        CustomerSession $session
    ): bool;

    public function canCancel(
        CustomerSession $session
    ): bool;
}
