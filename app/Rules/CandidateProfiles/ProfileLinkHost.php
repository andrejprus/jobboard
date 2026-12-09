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
        $host = is_string($value) ? parse_url($value, PHP_URL_HOST) : null;
        if (! is_string($host) || ! in_array(strtolower($host), $this->hosts, true)) {
            $fail('career_validation.url_hosts')->translate(['hosts' => implode(' / ', $this->hosts)]);
        }
    }
}
