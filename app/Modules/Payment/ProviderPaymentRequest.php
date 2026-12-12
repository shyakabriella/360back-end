<?php

namespace App\Modules\Payment;

use InvalidArgumentException;

final readonly class ProviderPaymentRequest
{
    public function __construct(
        public string $provider,
        public string $merchantAccount,
        public string $requestReference,
        public PaymentAmount $amount,
    ) {
        if (trim($provider) === '' || trim($merchantAccount) === '' || trim($requestReference) === '' || $amount->minorUnits === 0) {
            throw new InvalidArgumentException('Incomplete provider payment request.');
        }
    }
}
