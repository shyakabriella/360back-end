<?php

namespace App\Modules\QrCode\Contracts;

use App\Models\Hotel;

interface HotelQrAccessVerifier
{
    public function allowsQrAccess(Hotel $hotel): bool;
}
