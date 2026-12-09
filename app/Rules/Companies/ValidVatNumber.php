<?php

namespace App\Rules\Companies;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidVatNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/-]*$/D', $value)) {
            $fail('validation.regex')->translate();
        }
    }
}
