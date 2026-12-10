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
        return $value === 'XK' || self::isoCountry($value) !== null;
    }

    public static function matchesAlpha3(string $alpha2, string $alpha3): bool
    {
        return $alpha2 !== 'XK' && (self::isoCountry($alpha2)['alpha3'] ?? null) === $alpha3;
    }

    private static function isoCountry(string $code): ?array
    {
        try {
            return (new ISO3166)->alpha2($code);
        } catch (DomainException|OutOfBoundsException) {
            return null;
        }
    }
}
