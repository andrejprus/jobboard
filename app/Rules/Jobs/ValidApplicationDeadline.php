<?php

namespace App\Rules\Jobs;

use App\Support\Jobs\ApplicationDeadline;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidApplicationDeadline implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ApplicationDeadline::instant($value) === null) {
            $fail('validation.date')->translate();
        }
    }
}
