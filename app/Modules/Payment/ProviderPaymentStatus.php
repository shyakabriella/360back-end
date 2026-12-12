<?php

namespace App\Modules\Payment;

enum ProviderPaymentStatus
{
    case Pending;
    case Authorized;
    case Captured;
    case Failed;
    case Cancelled;
    case Expired;
}
