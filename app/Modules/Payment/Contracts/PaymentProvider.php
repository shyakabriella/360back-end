<?php

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\ProviderPayment;
use App\Modules\Payment\ProviderPaymentRequest;

interface PaymentProvider
{
    /**
     * Use the persisted request reference as the external idempotency reference.
     * Surface uncertain outcomes so the caller can inquire before another attempt.
     */
    public function initiate(ProviderPaymentRequest $request): ProviderPayment;

    /**
     * Query the trusted merchant account using the original request reference.
     */
    public function inquire(ProviderPaymentRequest $request): ProviderPayment;

    /**
     * Authenticate the original payload with the merchant's configured credentials.
     * Return null when authenticity or merchant identity cannot be established.
     *
     * @param  array<string, list<string>>  $headers
     */
    public function verifyCallback(string $merchantAccount, string $rawBody, array $headers): ?ProviderPayment;
}
