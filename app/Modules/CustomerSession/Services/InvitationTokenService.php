<?php

namespace App\Modules\CustomerSession\Services;

use InvalidArgumentException;

class InvitationTokenService
{
    public function generate(): string
    {
        return 'csi_'.bin2hex(random_bytes(32));
    }

    public function isValidFormat(string $token): bool
    {
        return preg_match(
            '/\Acsi_[a-f0-9]{64}\z/',
            $token
        ) === 1;
    }

    public function hash(string $token): string
    {
        if (! $this->isValidFormat($token)) {
            throw new InvalidArgumentException(
                'Invalid invitation token.'
            );
        }

        return hash('sha256', $token);
    }
}
