<?php

namespace App\Rules\Geography;

use Closure;
use DomainException;
use Illuminate\Contracts\Validation\ValidationRule;
use League\ISO3166\ISO3166;
use OutOfBoundsException;

final class ValidCountryCode implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail('jobboard_validation.country_code')->translate();
        }
    }

    public static function allows(string $value): bool
    {
        if ($value === 'XK') {
            return true;
        }

        try {
            (new ISO3166)->alpha2($value);

            return true;
        } catch (DomainException|OutOfBoundsException) {
            return false;
        }
    }
}
