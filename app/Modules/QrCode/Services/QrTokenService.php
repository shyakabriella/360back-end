<?php

namespace App\Modules\QrCode\Services;

use InvalidArgumentException;

class QrTokenService
{
    public function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function isValidFormat(string $token): bool
    {
        return preg_match(
            '/\A[a-f0-9]{64}\z/',
            $token
        ) === 1;
    }

    public function hash(string $token): string
    {
        if (! $this->isValidFormat($token)) {
            throw new InvalidArgumentException(
                'Invalid QR token format.'
            );
        }

        return hash('sha256', $token);
    }

    public function matches(
        string $token,
        string $hash
    ): bool {
        if (! $this->isValidFormat($token)) {
            return false;
        }

        return hash_equals(
            $hash,
            $this->hash($token)
        );
    }

    public function customerUrl(string $token): string
    {
        if (! $this->isValidFormat($token)) {
            throw new InvalidArgumentException(
                'Invalid QR token format.'
            );
        }

        $base = rtrim(config('table_qr.customer_url'), '/');

        $parts = parse_url($base);

        if (
            ! is_array($parts) ||
            empty($parts['host']) ||
            ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['query']) ||
            isset($parts['fragment'])
        ) {
            throw new InvalidArgumentException(
                'Invalid customer service URL.'
            );
        }

        if (
            app()->environment('production') &&
            $parts['scheme'] !== 'https'
        ) {
            throw new InvalidArgumentException(
                'HTTPS is required in production.'
            );
        }

        return $base
            .'/'.trim(config('table_qr.customer_path'), '/')
            .'/'.$token;
    }
}
