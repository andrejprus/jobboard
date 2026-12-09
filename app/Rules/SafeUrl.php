<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class SafeUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::allows($value)) {
            $fail('jobboard_validation.safe_url')->translate();
        }
    }

    public static function allows(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/[\x00-\x20\x7f]/', $value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return false;
        }

        $url = parse_url($value);

        return is_array($url) && in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)
            && ! empty($url['host']) && ! isset($url['user']) && ! isset($url['pass']);
    }
}
