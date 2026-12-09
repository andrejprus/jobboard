<?php

namespace App\Support\Account;

use Closure;

final class Passwords
{
    /** @return list<string|Closure> */
    public static function rules(): array
    {
        return [
            'required', 'string', 'min:12', 'max:72', 'confirmed',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                    $fail('The password must contain at most 72 UTF-8 bytes and must not contain a null character.');
                }
            },
        ];
    }
}
