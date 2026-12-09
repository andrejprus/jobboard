<?php

namespace App\Rules\Companies;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidCompanyRegistrationNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[\pL\pN][\pL\pN .\/-]*$/uD', $value)) {
            $fail('validation.regex')->translate();
        }
    }
}
