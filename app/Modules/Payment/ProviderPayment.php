<?php

namespace App\Modules\Payment;

use DateTimeImmutable;

final readonly class ProviderPayment
{
    public function __construct(
        public ProviderPaymentRequest $request,
        public string $transactionReference,
        public ProviderPaymentStatus $status,
        public ?DateTimeImmutable $occurredAt = null,
    ) {}

    public function matchesCapture(ProviderPaymentRequest $expected, string $expectedTransactionReference): bool
    {
        return $this->status === ProviderPaymentStatus::Captured
            && trim($expectedTransactionReference) !== ''
            && $this->transactionReference === $expectedTransactionReference
            && $this->request->provider === $expected->provider
            && $this->request->merchantAccount === $expected->merchantAccount
            && $this->request->requestReference === $expected->requestReference
            && $this->request->amount->currency === $expected->amount->currency
            && $this->request->amount->precision === $expected->amount->precision
            && $this->request->amount->minorUnits === $expected->amount->minorUnits;
    }
}
