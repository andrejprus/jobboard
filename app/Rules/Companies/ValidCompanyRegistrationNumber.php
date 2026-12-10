<?php

namespace App\Rules\Companies;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidCompanyRegistrationNumber implements ValidationRule
{
    public function __construct(private readonly ?string $country = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[\pL\pN][\pL\pN .\/-]*$/uD', $value)) {
            $fail('validation.regex')->translate();

            return;
        }

        $pattern = match ($this->country) {
            'LT' => '/^(?:[0-9]{7}|[0-9]{9})$/D',
            'LV' => '/^[0-9]{11}$/D',
            'EE' => '/^[0-9]{8}$/D',
            'FR' => '/^(?:[0-9]{3}(?: ?[0-9]{3}){2}(?: ?[0-9]{5})?)$/D',
            'GB' => '/^(?:[0-9]{8}|[A-Z]{2}[0-9]{6})$/Di',
            default => null,
        };
        if ($pattern !== null && preg_match($pattern, trim($value)) !== 1) {
            $fail('validation.regex')->translate();
        }
    }
}
