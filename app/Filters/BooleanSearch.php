<?php

namespace App\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Parses keyword queries such as `PHP AND Laravel`, `Vue OR React`, `PHP NOT WordPress`
 * or `"Vue.js" -jQuery` into OR-groups of required and excluded terms.
 *
 * AND binds tighter than OR, words next to each other are joined with AND,
 * and NOT (or a leading "-") excludes the following term.
 */
class BooleanSearch
{
    /**
     * @return list<array{include: list<string>, exclude: list<string>}>
     */
    public static function parse(string $query): array
    {
        preg_match_all('/"([^"]*)"|(\S+)/u', $query, $matches, PREG_SET_ORDER);

        $groups = [];
        $current = ['include' => [], 'exclude' => []];
        $negate = false;

        foreach ($matches as $match) {
            $quoted = isset($match[2]) ? false : true;
            $token = $quoted ? trim($match[1]) : $match[2];

            if (! $quoted && strcasecmp($token, 'OR') === 0) {
                $groups[] = $current;
                $current = ['include' => [], 'exclude' => []];
                $negate = false;

                continue;
            }
            if (! $quoted && strcasecmp($token, 'AND') === 0) {
                continue;
            }
            if (! $quoted && strcasecmp($token, 'NOT') === 0) {
                $negate = true;

                continue;
            }
            if (! $quoted && str_starts_with($token, '-') && strlen($token) > 1) {
                $negate = true;
                $token = substr($token, 1);
            }
            if ($token === '') {
                continue;
            }

            $current[$negate ? 'exclude' : 'include'][] = $token;
            $negate = false;
        }
        $groups[] = $current;

        return array_values(array_filter($groups, fn (array $g) => $g['include'] !== [] || $g['exclude'] !== []));
    }

    /**
     * Constrain the query: a row matches when it satisfies any group, and a group is
     * satisfied when every included term matches and no excluded term does.
     *
     * @param  Closure(Builder, string): void  $matchTerm  adds an OR-able "this term matches" condition
     */
    public static function apply(Builder $query, string $search, Closure $matchTerm): Builder
    {
        $groups = static::parse($search);
        if ($groups === []) {
            return $query;
        }

        return $query->where(function (Builder $any) use ($groups, $matchTerm) {
            foreach ($groups as $group) {
                $any->orWhere(function (Builder $all) use ($group, $matchTerm) {
                    foreach ($group['include'] as $term) {
                        $all->where(fn (Builder $q) => $matchTerm($q, $term));
                    }
                    foreach ($group['exclude'] as $term) {
                        $all->whereNot(fn (Builder $q) => $matchTerm($q, $term));
                    }
                });
            }
        });
    }

    /**
     * Add a case-insensitive "column contains term" condition. LIKE wildcards in the term
     * are matched literally (`100%` finds "100%", not everything starting with "100").
     */
    public static function whereContains(Builder $query, string $column, string $term, string $boolean = 'and'): Builder
    {
        return self::whereLiteralLike($query, $column, $term, $boolean, contains: true);
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public static function whereCaseInsensitiveEquals(Builder $query, string $column, string $term, string $boolean = 'and'): Builder
    {
        return self::whereLiteralLike($query, $column, $term, $boolean, contains: false);
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private static function whereLiteralLike(Builder $query, string $column, string $term, string $boolean, bool $contains): Builder
    {
        if (! str_contains($term, '%') && ! str_contains($term, '_')) {
            return $query->whereLike($column, $contains ? '%'.$term.'%' : $term, boolean: $boolean);
        }

        // Laravel compiles case-sensitive matching on SQLite. Bind its native
        // pattern so literal LIKE wildcards stay literal.
        $pattern = strtr($term, ['[' => '[[]', ']' => '[]]', '*' => '[*]', '?' => '[?]']);
        $pattern = preg_replace_callback('/[A-Za-z]/', static fn (array $letter): string => '['.strtolower($letter[0]).strtoupper($letter[0]).']', $pattern);

        return $query->where(static function (Builder $predicate) use ($column, $pattern, $contains): void {
            $predicate->whereLike($column, '', caseSensitive: true);
            $predicate->setBindings([$contains ? '*'.$pattern.'*' : $pattern]);
        }, boolean: $boolean);
    }

    /**
     * SQLite's built-in LIKE folds ASCII. Include the common Unicode case forms in the SQL fallback.
     *
     * @param  list<string>  $columns
     * @param  list<string>  $terms
     */
    public static function whereContainsAny(Builder $query, array $columns, array $terms, string $boolean = 'and'): void
    {
        if ($terms === []) {
            return;
        }

        $variants = $terms;
        foreach ($terms as $term) {
            if (preg_match('/[^\x00-\x7f]/u', $term)) {
                $variants[] = mb_strtolower($term);
                $variants[] = mb_strtoupper($term);
                $variants[] = mb_convert_case($term, MB_CASE_TITLE);
                $variants[] = mb_strtoupper(mb_substr($term, 0, 1)).mb_strtolower(mb_substr($term, 1));
            }
        }

        $query->where(function (Builder $matches) use ($columns, $variants): void {
            foreach (array_unique($variants) as $variant) {
                foreach ($columns as $column) {
                    self::whereContains($matches, $column, $variant, 'or');
                }
            }
        }, boolean: $boolean);
    }
}
