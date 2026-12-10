<?php

namespace App\Rules\Companies;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidVatNumber implements ValidationRule
{
    private const FORMATS = [
        'AT' => 'U[0-9]{8}', 'BE' => '[01][0-9]{9}', 'BG' => '[0-9]{9,10}', 'HR' => '[0-9]{11}',
        'CY' => '[0-9]{8}[A-Z]', 'CZ' => '[0-9]{8,10}', 'DK' => '[0-9]{8}', 'EE' => '[0-9]{9}',
        'FI' => '[0-9]{8}', 'FR' => '[A-HJ-NP-Z0-9]{2}[0-9]{9}', 'DE' => '[0-9]{9}', 'GR' => '[0-9]{9}',
        'HU' => '[0-9]{8}', 'IE' => '(?:[0-9]{7}[A-Z]{1,2}|[0-9][A-Z][0-9]{5}[A-Z])',
        'IT' => '[0-9]{11}', 'LV' => '[0-9]{11}', 'LT' => '(?:[0-9]{9}|[0-9]{12})', 'LU' => '[0-9]{8}',
        'MT' => '[0-9]{8}', 'NL' => '[0-9]{9}B[0-9]{2}', 'PL' => '[0-9]{10}', 'PT' => '[0-9]{9}',
        'RO' => '[0-9]{2,10}', 'SK' => '[0-9]{10}', 'SI' => '[0-9]{8}',
        'ES' => '(?:[A-Z][0-9]{7}[A-Z0-9]|[0-9]{8}[A-Z])', 'SE' => '[0-9]{12}',
    ];

    public function __construct(private readonly ?string $country = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/-]*$/D', $value)) {
            $fail('validation.regex')->translate();

            return;
        }

        $format = self::FORMATS[$this->country] ?? null;
        if ($format === null) {
            return;
        }

        $prefix = $this->country === 'GR' ? 'EL' : $this->country;
        $number = strtoupper(str_replace([' ', '.', '-'], '', $value));
        if (preg_match('/^(?:'.$prefix.')?(?:'.$format.')$/D', $number) !== 1) {
            $fail('validation.regex')->translate();
        }
    }
}
