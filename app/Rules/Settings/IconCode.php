<?php

namespace App\Rules\Settings;

use App\Support\Icons\TablerIconCatalog;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class IconCode implements ValidationRule
{
    /** @param list<string> $legacyCodes */
    public function __construct(private array $legacyCodes = []) {}

    public function allows(string $value): bool
    {
        return in_array($value, $this->legacyCodes, true)
            || (str_starts_with($value, 'tabler:') && TablerIconCatalog::contains($value));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->allows($value)) {
            $fail('icons.validation.invalid_code')->translate();
        }
    }
}
