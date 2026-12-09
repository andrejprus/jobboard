<?php

namespace App\Support\Account;

use Closure;

final class Passwords
{
    public static function rules(): \SanderMuller\FluentValidation\Rules\PasswordRule
    {
        return \SanderMuller\FluentValidation\FluentRule::password(12, defaults: false)->required()->max(72)->confirmed()
            ->rule(static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                    $fail(__('jobboard_validation.password_bytes'));
                }
            });
    }
}
