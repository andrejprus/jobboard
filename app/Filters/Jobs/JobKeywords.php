<?php

namespace App\Filters\Jobs;

use App\Filters\BooleanSearch;
use App\Filters\JobCategories\OccupationSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobFormDetails;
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
        $skills = Skill::query()->visibleForDiscovery()->select($skill->getQualifiedKeyName());
        SkillNameFilter::apply($skills, $terms);

        $categories = OccupationSearch::matching('categories', $search)->select('native_id');
        $profession = OccupationSearch::matching('professions', $search)->select('id');
        $branches = OccupationSearch::matching('subcategories', $search)->select('id');
        $specializations = OccupationSearch::matching('positions', $search)->select('id');
        $forms = JobFormDetails::query()->whereIn('profession_id', $profession)
            ->orWhereIn('subcategory_id', $branches)->orWhereIn('specialization_id', $specializations)
            ->orWhereIn('specialization_id', $profession)
            ->orWhereHas('additionalCategories', static fn (Builder $other) => $other
                ->whereIn($other->getModel()->getQualifiedKeyName(), $categories))->select('job_id');

        $query->where(function (Builder $matches) use ($job, $terms, $companies, $skills, $skill, $categories, $forms): void {
            BooleanSearch::whereContainsAny($matches, $job->qualifyColumns(['title', 'description']), $terms);
            $matches->orWhereIn($job->qualifyColumn('category_id'), $categories)
                ->orWhereIn($job->getQualifiedKeyName(), $forms)
                ->orWhereIn($job->qualifyColumn('company_id'), $companies)
                ->orWhereHas('skills', static fn (Builder $linked) => $linked->whereIn($skill->getQualifiedKeyName(), $skills));
        });
    }
}
