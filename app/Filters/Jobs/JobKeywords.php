<?php

namespace App\Filters\Jobs;

use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Skills\Skill;
use App\Queries\Skills\SkillNameFilter;
use App\Support\Jobs\SearchTerms;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PDO;
use WeakMap;

final class JobKeywords
{
    /** @var WeakMap<Connection, bool>|null */
    private static ?WeakMap $support = null;

    public static function apply(Builder $query, string $search, bool $publicIndex): void
    {
        $terms = SearchTerms::expand($search);
        $trigrams = array_values(array_filter($terms, static fn (string $term): bool => mb_strlen($term) >= 3 && ! str_contains($term, "\0")));
        $useIndex = $publicIndex && $trigrams !== [] && self::hasIndex($query->getModel()->getConnection());
        $fallback = $useIndex ? array_values(array_diff($terms, $trigrams)) : $terms;
        $companies = Company::query()->select('id');
        BooleanSearch::whereContainsAny($companies, ['companies.name'], $terms);
        $skills = Skill::query()->select('id');
        SkillNameFilter::apply($skills, $terms);

        $query->where(function (Builder $matches) use ($trigrams, $useIndex, $fallback, $companies, $skills): void {
            if ($useIndex) {
                $phrases = array_unique(array_map(static fn (string $term): string => '"'.str_replace('"', '""', mb_strtolower($term)).'"', $trigrams));
                $matches->whereIn('job_listings.id', fn (QueryBuilder $index) => $index->select('rowid')->from('job_listing_search')
                    ->whereRaw('job_listing_search MATCH ?', [implode(' OR ', $phrases)]));
            }

            BooleanSearch::whereContainsAny($matches, ['job_listings.title', 'job_listings.description'], $fallback, 'or');
            $matches->orWhereIn('job_listings.company_id', $companies)
                ->orWhereIn('job_listings.id', fn (QueryBuilder $jobSkills) => $jobSkills->from('job_skill')
                    ->select('job_listing_id')->whereIn('skill_id', $skills));
        });
    }

    private static function hasIndex(Connection $connection): bool
    {
        if ($connection->getDriverName() !== 'sqlite') {
            return false;
        }

        self::$support ??= new WeakMap;

        return self::$support[$connection] ??= version_compare((string) $connection->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION), '3.34.0', '>=')
            && (bool) $connection->scalar("SELECT EXISTS (SELECT 1 FROM sqlite_schema WHERE name = 'job_listing_search' AND type = 'table')
                AND EXISTS (SELECT 1 FROM pragma_module_list WHERE name = 'fts5')");
    }
}
