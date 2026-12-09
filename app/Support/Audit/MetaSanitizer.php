<?php

namespace App\Support\Audit;

/**
 * Strips secrets from the free-form `meta` of audit logs and security events before they are stored:
 * keys that look like passwords, tokens, secrets, API keys, authorization headers, cookies or two-factor data.
 * Nested arrays are cleaned recursively. Keys are matched case-insensitively, `-` counting as `_`.
 */
final class MetaSanitizer
{
    private const SENSITIVE_KEY = '/password|token|secret|authorization|cookie|_key$|^two_factor/';

    /**
     * @param  array<array-key, mixed>  $meta
     * @return array<array-key, mixed>
     */
    public static function clean(array $meta): array
    {
        $clean = [];

        foreach ($meta as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY, str_replace('-', '_', strtolower($key))) === 1) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::clean($value) : $value;
        }

        return $clean;
    }
}
