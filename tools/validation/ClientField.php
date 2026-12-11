<?php

declare(strict_types=1);

enum UnresolvedRule
{
    case Value;
}

/** Only format and size constraints can leave the offline generator. */
final class ClientField
{
    public function __construct(public readonly array $rules = []) {}

    public function with(string $method, array $args = []): self
    {
        $rules = $this->rules;
        $first = $args[0] ?? null;
        switch ($method) {
            case 'rule':
            case 'rules':
                foreach (is_array($first) ? $first : [$first] as $entry) {
                    $additional = $entry instanceof self ? $entry->rules : (is_string($entry) ? self::literal($entry)->rules : []);
                    if (($additional['type'] ?? null) === 'string' && isset($rules['type'])) {
                        unset($additional['type']);
                    }
                    $rules = [...$rules, ...$additional];
                }
                break;
            case 'string':
                $rules['type'] ??= 'string';
                break;
            case 'email':
            case 'date':
            case 'url':
            case 'integer':
            case 'numeric':
            case 'boolean':
            case 'array':
                $rules['type'] = $method;
                break;
            case 'list':
                $rules['type'] = 'array';
                break;
            case 'image':
            case 'file':
                $rules['_file'] = true;
                break;
            case 'password':
                $rules['type'] = 'string';
                if (is_int($first)) {
                    $rules['_min'] = $first;
                }
                break;
            case 'accepted':
            case 'required':
            case 'nullable':
            case 'sometimes':
            case 'confirmed':
                if ($method !== 'confirmed' || ! $args) {
                    $rules[$method] = true;
                }
                break;
            case 'min':
            case 'max':
                if (is_numeric($first)) {
                    $rules['_'.$method] = $first + 0;
                }
                break;
            case 'between':
            case 'size':
                if (is_numeric($first)) {
                    $rules['_min'] = $first + 0;
                }
                $max = $method === 'size' ? $first : ($args[1] ?? null);
                if (is_numeric($max)) {
                    $rules['_max'] = $max + 0;
                }
                break;
            case 'same':
                if (is_string($first)) {
                    $rules['same'] = $first;
                }
                break;
            case 'requiredIf':
            case 'requiredUnless':
                if (is_bool($first)) {
                    if ($first === ($method === 'requiredIf')) {
                        $rules['required'] = true;
                    }
                } elseif (is_string($first)) {
                    $values = array_slice($args, 1);
                    if ($values && array_all($values, static fn ($value) => is_scalar($value))) {
                        $rules[$method] = ['field' => $first, 'values' => $values];
                    }
                }
                break;
            case 'requiredWith':
            case 'requiredWithout':
                if ($args && array_all($args, static fn ($value) => is_string($value))) {
                    $rules[$method] = $args;
                }
                break;
            case 'in':
                $values = is_array($first) ? $first : $args;
                if ($values && array_all($values, static fn ($value) => is_string($value) || is_int($value))) {
                    $rules['enum'] = array_values($values);
                }
                break;
            case 'enum':
                if (is_string($first) && is_subclass_of($first, BackedEnum::class)) {
                    $rules['enum'] = array_column($first::cases(), 'value');
                }
                break;
            case 'only':
            case 'except':
                $cases = is_array($first) ? $first : $args;
                if (isset($rules['enum']) && $cases && array_all($cases, static fn ($value) => $value instanceof BackedEnum)) {
                    $values = array_column($cases, 'value');
                    $rules['enum'] = array_values(array_filter($rules['enum'], static fn ($value) => in_array($value, $values, true) === ($method === 'only')));
                }
                break;
            case 'each':
                $child = self::fromValue($first);
                if ($child->rules) {
                    $rules['_each'] = $child;
                }
                break;
            case 'prohibited':
            case 'missing':
            case 'exclude':
                $rules['_excluded'] = true;
                break;
            case 'prohibitedIf':
            case 'excludeIf':
                if ($first === true) {
                    $rules['_excluded'] = true;
                }
                break;
            case 'when':
            case 'unless':
                // An unresolved conditional may make the field optional or exclude it.
                $rules['sometimes'] = true;
                break;
        }

        return new self($rules);
    }

    public static function fromValue(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        return (new self)->with('rules', [is_array($value) ? $value : [$value]]);
    }

    public static function literal(string $rule): self
    {
        $field = new self;
        // A PCRE may itself include a pipe. Its syntax is never executed in a browser.
        foreach (str_contains($rule, 'regex:') ? [$rule] : explode('|', $rule) as $part) {
            [$name, $arguments] = array_pad(explode(':', $part, 2), 2, null);
            if (! preg_match('/^[a-z_]+$/D', $name)) {
                continue;
            }
            $name = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $name))));
            if (in_array($name, ['rule', 'rules'], true)) {
                continue;
            }
            $field = $field->with($name, $arguments === null ? [] : explode(',', $arguments));
        }

        return $field;
    }

    public function entries(string $key): array
    {
        $rules = $this->rules;
        if ($rules['_excluded'] ?? false) {
            return [];
        }
        $children = isset($rules['_each']) ? $rules['_each']->entries($key.'.*') : [];
        if (isset($rules['sometimes'])) {
            unset($rules['required'], $rules['requiredIf'], $rules['requiredUnless'], $rules['requiredWith'], $rules['requiredWithout'], $rules['accepted']);
        }
        $size = isset($rules['_file']) ? 'FileKiB' : match ($rules['type'] ?? null) {
            'string', 'email', 'url' => 'Length',
            'integer', 'numeric' => '',
            'array' => 'Items',
            default => null,
        };
        foreach (['min', 'max'] as $limit) {
            if ($size !== null && isset($rules['_'.$limit])) {
                $rules[$limit.$size] = $rules['_'.$limit];
            }
        }
        unset($rules['sometimes'], $rules['_min'], $rules['_max'], $rules['_file'], $rules['_each']);
        ksort($rules);

        return ($rules ? [$key => $rules] : []) + $children;
    }
}
