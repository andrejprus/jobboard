<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;

final readonly class ValidPhoneNumber implements ValidationRule
{
    public function __construct(private ?string $region = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value, $this->region)) {
            $fail('jobboard_validation.phone')->translate();
        }
    }

    public static function allows(string $value, ?string $region = null): bool
    {
        if (! preg_match('/^\+?[0-9][0-9 ().-]{4,33}[0-9]$/D', $value)) {
            return false;
        }
        try {
            $phones = PhoneNumberUtil::getInstance();

            return $phones->isValidNumber($phones->parse($value, $region));
        } catch (NumberParseException) {
            return false;
        }
    }
}
