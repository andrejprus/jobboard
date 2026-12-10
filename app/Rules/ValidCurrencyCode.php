<?php

namespace App\Rules;

use App\Support\MinorUnits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class ValidCurrencyCode implements ValidationRule
{
    public function __construct(private bool $allowLowercase = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pattern = $this->allowLowercase ? '/^[A-Za-z]{3}$/D' : '/^[A-Z]{3}$/D';
        if (! is_string($value) || ! preg_match($pattern, $value) || MinorUnits::scale($value) === null) {
            $fail('validation.regex')->translate();
        }
    }
}
