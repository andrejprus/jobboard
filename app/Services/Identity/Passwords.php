<?php

namespace App\Services\Identity;

use Closure;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\PasswordRule;

final class Passwords
{
    public static function rules(): PasswordRule
    {
        $maximum = config('hashing.driver') === 'bcrypt' ? 72 : 1024;
        $password = FluentRule::password(12, defaults: false)->required()->max($maximum)->confirmed()
            ->rule(static function (string $attribute, mixed $value, Closure $fail) use ($maximum): void {
                if (is_string($value) && (strlen($value) > $maximum || str_contains($value, "\0"))) {
                    $fail(__('jobboard_validation.password_bytes', ['max' => $maximum]));
                }
            });

        return config('identity.check_compromised_passwords') ? $password->uncompromised() : $password;
    }
}
