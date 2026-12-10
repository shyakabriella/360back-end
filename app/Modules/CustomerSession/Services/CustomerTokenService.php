<?php

namespace App\Modules\CustomerSession\Services;

use InvalidArgumentException;

class CustomerTokenService
{
    public function generate(): string
    {
        return 'cst_'.bin2hex(random_bytes(32));
    }

    public function isValidFormat(string $token): bool
    {
        return preg_match(
            '/\Acst_[a-f0-9]{64}\z/',
            $token
        ) === 1;
    }

    public function hash(string $token): string
    {
        if (! $this->isValidFormat($token)) {
            throw new InvalidArgumentException(
                'Invalid customer access token.'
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
}
