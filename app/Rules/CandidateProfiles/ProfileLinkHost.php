<?php

namespace App\Rules\CandidateProfiles;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class ProfileLinkHost implements ValidationRule
{
    /** @param list<string> $hosts */
    public function __construct(private array $hosts) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $host = is_string($value) ? strtolower((string) parse_url($value, PHP_URL_HOST)) : '';
        foreach ($this->hosts as $allowed) {
            if (str_starts_with($allowed, '.') ? str_ends_with($host, $allowed) : $host === $allowed) {
                return;
            }
        }

        $domains = array_unique(array_map(fn (string $domain) => ltrim($domain, '.'), $this->hosts));
        $fail('career_validation.url_hosts')->translate(['hosts' => implode(' / ', $domains)]);
    }
}
