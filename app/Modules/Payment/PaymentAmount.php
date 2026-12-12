<?php

namespace App\Modules\Payment;

use InvalidArgumentException;
use OverflowException;

final readonly class PaymentAmount
{
    public function __construct(
        public string $currency,
        public int $precision,
        public int $minorUnits,
    ) {
        if (! preg_match('/\A[A-Z]{3}\z/', $currency) || $precision < 0 || $minorUnits < 0) {
            throw new InvalidArgumentException('Invalid payment amount.');
        }
    }

    public static function fromDecimal(string $amount, string $currency, int $precision): self
    {
        if ($precision < 0 || ! preg_match('/\A([0-9]+)(?:\.([0-9]+))?\z/', $amount, $parts)) {
            throw new InvalidArgumentException('Invalid payment amount.');
        }

        $fraction = $parts[2] ?? '';

        if (strlen($fraction) > $precision) {
            throw new InvalidArgumentException('Payment amount exceeds the currency precision.');
        }

        $digits = ltrim($parts[1].$fraction, '0');

        if ($digits === '') {
            return new self($currency, $precision, 0);
        }

        $maximum = (string) PHP_INT_MAX;
        $padding = $precision - strlen($fraction);

        if ($padding > strlen($maximum) - strlen($digits)) {
            throw new OverflowException('Payment amount exceeds the supported range.');
        }

        $minorUnits = $digits.str_repeat('0', $padding);

        if (strlen($minorUnits) === strlen($maximum) && strcmp($minorUnits, $maximum) > 0) {
            throw new OverflowException('Payment amount exceeds the supported range.');
        }

        return new self($currency, $precision, (int) $minorUnits);
    }

    public function minus(self $amount): self
    {
        if ($this->currency !== $amount->currency || $this->precision !== $amount->precision) {
            throw new InvalidArgumentException('Payment amounts use different currencies or precision.');
        }

        return new self($this->currency, $this->precision, $this->minorUnits - $amount->minorUnits);
    }
}
