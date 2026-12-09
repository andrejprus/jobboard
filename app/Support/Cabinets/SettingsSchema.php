<?php

namespace App\Support\Cabinets;

use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\RuleSet;
use Illuminate\Validation\ValidationException;

/**
 * A fixed set of typed settings with defaults and validation rules. Used for the per-user settings of each
 * cabinet (UserSetting) and for the platform settings (PlatformSetting); unknown keys are never stored.
 */
final class SettingsSchema
{
    /**
     * @param  array<string, array{type: 'bool'|'int'|'string', default: mixed, rules: list<mixed>}>  $fields
     */
    public function __construct(private readonly array $fields) {}

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return array_map(fn (array $field) => $field['default'], $this->fields);
    }

    /**
     * Validation rules per key, ready for a FormRequest. Every key is optional (`sometimes`) so a client
     * may send only the settings it changes.
     *
     * @return array<string, \SanderMuller\FluentValidation\Rules\FieldRule>
     */
    public function rules(): array
    {
        return array_map(fn (array $field) => FluentRule::field()->sometimes()->rule($field['rules']), $this->fields);
    }

    /**
     * Validate and normalize the known keys of $values (unknown keys are dropped).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $values): array
    {
        $validated = (RuleSet::from($this->rules()))->validate($values);

        $normalized = [];
        foreach ($validated as $key => $value) {
            $normalized[$key] = $this->normalize($this->fields[$key]['type'], $value);
        }

        return $normalized;
    }

    /**
     * The defaults overlaid with the stored values of known keys.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function resolve(array $stored): array
    {
        return [...$this->defaults(), ...array_intersect_key($stored, $this->fields)];
    }

    public function has(string $key): bool
    {
        return isset($this->fields[$key]);
    }

    private function normalize(string $type, mixed $value): mixed
    {
        return match ($type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            'int' => (int) $value,
            default => $value === null || trim((string) $value) === '' ? null : trim((string) $value),
        };
    }
}
