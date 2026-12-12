<?php

namespace App\Modules\Authentication\Rules;

use Closure;
use Illuminate\Validation\Rules\Password;

final class AccountPassword
{
    /** @return list<string|Password|Closure> */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'max:64',
            Password::min(12)->mixedCase()->numbers()->symbols(),
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password exceeds 72 bytes.');
                }
            },
        ];
    }
}
