<?php

namespace App\Rules\Settings;

use App\Models\Settings\PlatformSetting;
use App\Support\Icons\LucideIconCatalog;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class IconCode implements ValidationRule
{
    /** @param list<string> $legacyCodes */
    public function __construct(private array $legacyCodes = []) {}

    public function allows(string $value): bool
    {
        return in_array($value, $this->legacyCodes, true)
            || ((str_starts_with($value, 'lucide:') || str_starts_with($value, 'tabler:')) && LucideIconCatalog::contains($value));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $existing = PlatformSetting::get($attribute);
        if (! is_string($value) || ! $this->allows($value)
            || ! LucideIconCatalog::selectable($value, is_string($existing) ? $existing : null)) {
            $fail('icons.validation.invalid_code')->translate();
        }
    }
}
