<?php

namespace App\Modules\Menu\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class MenuPriceService
{
    public function normalize(
        mixed $price,
        bool $allowZero = false
    ): string {
        if (! is_string($price) && ! is_int($price)) {
            throw ValidationException::withMessages([
                'price' => 'Send price as a decimal string.',
            ]);
        }

        $value = (string) $price;

        if (! preg_match(
            '/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/',
            $value
        )) {
            throw ValidationException::withMessages([
                'price' => 'Invalid monetary amount.',
            ]);
        }

        $parts = explode('.', $value);

        $whole = ltrim($parts[0], '0');

        $whole = $whole === '' ? '0' : $whole;

        $fraction = str_pad(
            $parts[1] ?? '',
            2,
            '0',
            STR_PAD_RIGHT
        );

        if (
            (int) $whole > 999999999 ||
            (
                (int) $whole === 999999999 &&
                $fraction !== '00'
            )
        ) {
            throw ValidationException::withMessages([
                'price' => 'Price exceeds the permitted maximum.',
            ]);
        }

        if (
            $whole === '0' &&
            $fraction === '00' &&
            ! $allowZero &&
            ! config('digital_menu.allow_free_items')
        ) {
            throw ValidationException::withMessages([
                'price' => 'Free menu items are disabled.',
            ]);
        }

        return $whole.'.'.$fraction;
    }

    public function validateChange(User $actor, string $reason): void
    {
        if (! $actor->exists || $actor->getKey() === null) {
            throw new AuthorizationException('A persisted staff actor is required.');
        }

        if (blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A valid price change reason is required.',
            ]);
        }
    }
}
