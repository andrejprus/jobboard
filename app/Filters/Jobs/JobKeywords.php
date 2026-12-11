<?php

namespace App\Filters\Jobs;

use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Queries\Skills\SkillNameFilter;
use App\Support\Jobs\SearchTerms;
use Illuminate\Database\Eloquent\Builder;

final class JobKeywords
{
    /** @param Builder<JobListing> $query */
    public static function apply(Builder $query, string $search): void
    {
        $terms = SearchTerms::expand($search);
        if ($terms === []) {
            return;
        }

        $job = $query->getModel();
        $company = new Company;
        $companies = Company::query()->select($company->getQualifiedKeyName());
        BooleanSearch::whereContainsAny($companies, [$company->qualifyColumn('name')], $terms);
        $skill = new Skill;
        $skills = Skill::query()->select($skill->getQualifiedKeyName());
        SkillNameFilter::apply($skills, $terms);

        $query->where(function (Builder $matches) use ($job, $terms, $companies, $skills, $skill): void {
            BooleanSearch::whereContainsAny($matches, $job->qualifyColumns(['title', 'description']), $terms);
            $matches->orWhereIn($job->qualifyColumn('company_id'), $companies)
                ->orWhereHas('skills', static fn (Builder $linked) => $linked->whereIn($skill->getQualifiedKeyName(), $skills));
        });
    }
}
