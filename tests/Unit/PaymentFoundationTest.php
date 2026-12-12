<?php

use App\Modules\Payment\PaymentAmount;
use App\Modules\Payment\ProviderPayment;
use App\Modules\Payment\ProviderPaymentRequest;
use App\Modules\Payment\ProviderPaymentStatus;

it('computes change in whole and fractional currencies', function (string $currency, int $precision, string $tendered, string $accepted, int $change) {
    $cash = PaymentAmount::fromDecimal($tendered, $currency, $precision);
    $payment = PaymentAmount::fromDecimal($accepted, $currency, $precision);

    expect($cash->minus($payment)->minorUnits)->toBe($change);
})->with([
    ['RWF', 0, '20000', '18500', 1500],
    ['USD', 2, '20.01', '18.51', 150],
    ['KWD', 3, '02.0', '1.999', 1],
]);

it('rejects invalid decimal inputs', function (string $amount, string $currency, int $precision) {
    expect(fn () => PaymentAmount::fromDecimal($amount, $currency, $precision))
        ->toThrow(InvalidArgumentException::class);
})->with([
    ['-1', 'USD', 2],
    ['1e3', 'USD', 2],
    ['1.001', 'USD', 2],
    ['18.0', 'RWF', 0],
    ['1', 'usd', 2],
    ['1', 'USD', -1],
]);

it('rejects subtraction across currencies, precision or available balances', function (PaymentAmount $deduction) {
    expect(fn () => (new PaymentAmount('USD', 2, 100))->minus($deduction))
        ->toThrow(InvalidArgumentException::class);
})->with([
    new PaymentAmount('EUR', 2, 100),
    new PaymentAmount('USD', 3, 100),
    new PaymentAmount('USD', 2, 101),
]);

it('checks overflow before converting the decimal string to an integer', function () {
    expect(PaymentAmount::fromDecimal((string) PHP_INT_MAX, 'RWF', 0)->minorUnits)->toBe(PHP_INT_MAX)
        ->and(fn () => PaymentAmount::fromDecimal((string) PHP_INT_MAX, 'USD', 2))->toThrow(OverflowException::class)
        ->and(fn () => PaymentAmount::fromDecimal(substr((string) PHP_INT_MAX, 0, -1).'9', 'RWF', 0))->toThrow(OverflowException::class)
        ->and(fn () => PaymentAmount::fromDecimal('1', 'USD', PHP_INT_MAX))->toThrow(OverflowException::class);
});

it('rejects zero provider payments', function () {
    expect(fn () => new ProviderPaymentRequest('adapter', 'merchant', 'request', new PaymentAmount('USD', 2, 0)))
        ->toThrow(InvalidArgumentException::class);
});

it('accepts only a capture matching the expected provider transaction and financial context', function (
    string $provider,
    string $merchant,
    string $requestReference,
    string $transactionReference,
    string $currency,
    int $precision,
    int $amount,
    ProviderPaymentStatus $status,
    bool $matches
) {
    $expected = new ProviderPaymentRequest('adapter', 'merchant', 'request', new PaymentAmount('USD', 2, 100));
    $observed = new ProviderPaymentRequest($provider, $merchant, $requestReference, new PaymentAmount($currency, $precision, $amount));
    $payment = new ProviderPayment($observed, $transactionReference, $status);

    expect($payment->matchesCapture($expected, 'transaction'))->toBe($matches)
        ->and($payment->matchesCapture($expected, ''))->toBeFalse();
})->with([
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Captured, true],
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Authorized, false],
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Pending, false],
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Failed, false],
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Cancelled, false],
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Expired, false],
    ['other', 'merchant', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Captured, false],
    ['adapter', 'other', 'request', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Captured, false],
    ['adapter', 'merchant', 'other', 'transaction', 'USD', 2, 100, ProviderPaymentStatus::Captured, false],
    ['adapter', 'merchant', 'request', 'other', 'USD', 2, 100, ProviderPaymentStatus::Captured, false],
    ['adapter', 'merchant', 'request', 'transaction', 'EUR', 2, 100, ProviderPaymentStatus::Captured, false],
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 3, 100, ProviderPaymentStatus::Captured, false],
    ['adapter', 'merchant', 'request', 'transaction', 'USD', 2, 101, ProviderPaymentStatus::Captured, false],
]);
