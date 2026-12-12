<?php

namespace App\Filters\Candidates;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final class CandidateBooleanQuery
{
    /** @var list<string> */
    private array $tokens;

    private int $position = 0;

    private int $terms = 0;

    private function __construct(string $input)
    {
        preg_match_all('/\s+|"[^"]*"|[()]|[^"()\s]+/u', $input, $matches);
        if (implode('', $matches[0]) !== $input) {
            throw new InvalidArgumentException('syntax');
        }

        $this->tokens = array_values(array_filter($matches[0], static fn (string $token): bool => preg_match('/^\s+$/u', $token) !== 1));
    }

    /**
     * @return array{operator: string, value?: string, children?: list<array>}
     */
    public static function parse(string $input): array
    {
        if (mb_strlen($input) > 255) {
            throw new InvalidArgumentException('complexity');
        }

        $parser = new self($input);
        $node = $parser->alternatives(0);
        if ($parser->peek() !== null) {
            throw new InvalidArgumentException('syntax');
        }

        return $node;
    }

    /** @param Closure(Builder, string, bool): void $term */
    public static function apply(Builder $query, array $node, Closure $term): void
    {
        $plan = self::plan($node);
        $query->where(fn (Builder $group) => self::expression($group, $plan, $term));
    }

    /**
     * Push negations to terms and visit the deepest operands first. SQLite can reduce
     * those groups before parsing their siblings. No operand or binding is repeated.
     */
    private static function plan(array $node, bool $negated = false): array
    {
        if (isset($node['value'])) {
            return $node + ['negated' => $negated, 'depth' => $negated ? 1 : 0];
        }
        if ($node['operator'] === 'NOT') {
            return self::plan($node['children'][0], ! $negated);
        }

        $operator = ($node['operator'] === 'OR') !== $negated ? 'OR' : 'AND';
        $children = [];
        foreach ($node['children'] as $operand) {
            $child = self::plan($operand, $negated);
            if ($child['operator'] === $operator) {
                array_push($children, ...$child['children']);
            } else {
                $children[] = $child;
            }
        }
        usort($children, static fn (array $a, array $b) => $b['depth'] <=> $a['depth']);

        return ['operator' => $operator, 'children' => $children, 'depth' => $children[0]['depth'] + 1];
    }

    private static function expression(Builder $query, array $node, Closure $term): void
    {
        $operator = $node['operator'];
        if (isset($node['value'])) {
            if ($node['negated']) {
                $query->whereNot(fn (Builder $group) => $term($group, $node['value'], $operator === 'phrase'));
            } else {
                $term($query, $node['value'], $operator === 'phrase');
            }

            return;
        }

        foreach ($node['children'] as $child) {
            $query->where(fn (Builder $group) => self::expression($group, $child, $term), boolean: $operator === 'OR' ? 'or' : 'and');
        }
    }

    private function alternatives(int $depth): array
    {
        $children = [$this->conjunction($depth)];
        while ($this->peek() === 'OR') {
            $this->position++;
            $children[] = $this->conjunction($depth);
        }

        return count($children) === 1 ? $children[0] : ['operator' => 'OR', 'children' => $children];
    }

    private function conjunction(int $depth): array
    {
        $children = [$this->operand($depth)];
        while (! in_array($next = $this->peek(), [null, 'OR', ')'], true)) {
            if ($next === 'AND') {
                $this->position++;
            }
            $children[] = $this->operand($depth);
        }

        return count($children) === 1 ? $children[0] : ['operator' => 'AND', 'children' => $children];
    }

    private function operand(int $depth): array
    {
        if ($depth > 8) {
            throw new InvalidArgumentException('complexity');
        }
        $token = $this->tokens[$this->position] ?? '';
        $operator = $this->peek();
        $this->position++;

        if ($operator === 'NOT') {
            return ['operator' => 'NOT', 'children' => [$this->operand($depth + 1)]];
        }
        if ($operator === '(') {
            $node = $this->alternatives($depth + 1);
            if ($this->peek() !== ')') {
                throw new InvalidArgumentException('syntax');
            }
            $this->position++;

            return $node;
        }

        $phrase = str_starts_with($token, '"');
        $value = $phrase ? preg_replace('/^\s+|\s+$/u', '', substr($token, 1, -1)) : $token;
        if ($value === '' || in_array($operator, ['AND', 'OR', ')'], true)) {
            throw new InvalidArgumentException('syntax');
        }
        if (++$this->terms > 16) {
            throw new InvalidArgumentException('complexity');
        }

        return ['operator' => $phrase ? 'phrase' : 'term', 'value' => $value];
    }

    private function peek(): ?string
    {
        return isset($this->tokens[$this->position]) ? strtoupper($this->tokens[$this->position]) : null;
    }
}
