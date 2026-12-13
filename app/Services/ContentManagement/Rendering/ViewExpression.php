<?php

namespace App\Services\ContentManagement\Rendering;

use ArrayAccess;
use LogicException;

/** Evaluates only the data operations emitted by the build. No source code or dynamic method calls. */
final readonly class ViewExpression
{
    public function __construct(private ViewHelpers $helpers) {}

    public function read(mixed $expr, array $scope): mixed
    {
        if (! is_array($expr)) {
            return $expr;
        }

        $op = $expr[0];
        if ($op === 'var') {
            return $scope[$expr[1]] ?? null;
        }
        if ($op === 'list') {
            return $this->items($expr, $scope);
        }
        if ($op === 'call') {
            $args = [];
            for ($i = 2; $i < count($expr); $i++) {
                $args[] = $this->read($expr[$i], $scope);
            }

            return $this->helpers->call($expr[1], $args);
        }

        $left = $this->read($expr[1], $scope);

        // Keep conditionals lazy. Many public responses omit optional fields entirely.
        return match ($op) {
            '!' => ! $left,
            '?' => $this->read($expr[$left ? 2 : 3], $scope),
            '??' => $left ?? $this->read($expr[2], $scope),
            '||' => $left ?: $this->read($expr[2], $scope),
            '&&' => $left ? $this->read($expr[2], $scope) : $left,
            'get' => $this->property($left, $this->read($expr[2], $scope)),
            default => $this->binary($op, $left, $this->read($expr[2], $scope)),
        };
    }

    private function property(mixed $value, mixed $key): mixed
    {
        if (is_array($value) || $value instanceof ArrayAccess) {
            return $value[$key] ?? null;
        }

        return is_object($value) ? ($value->{$key} ?? null) : null;
    }

    private function items(array $expr, array $scope): array
    {
        $result = [];
        foreach (array_slice($expr, 1) as $entry) {
            if ($entry[0] === 'pair') {
                $result[$this->read($entry[1], $scope)] = $this->read($entry[2], $scope);
            } elseif ($entry[0] === 'spread') {
                $result = [...$result, ...($this->read($entry[1], $scope) ?? [])];
            } else {
                $result[] = $this->read($entry[1], $scope);
            }
        }

        return $result;
    }

    private function binary(string $op, mixed $a, mixed $b): mixed
    {
        return match ($op) {
            '===' => $a === $b,
            '!==' => $a !== $b,
            '>' => $a > $b,
            '>=' => $a >= $b,
            '<' => $a < $b,
            '<=' => $a <= $b,
            '+' => is_string($a) || is_string($b) ? $a.$b : $a + $b,
            '-' => $a - $b,
            '*' => $a * $b,
            '/' => $a / $b,
            default => throw new LogicException('Unknown view operator '.$op),
        };
    }
}
