<?php

namespace App\Filters\Candidates;

use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Skills\Skill;
use App\Queries\Skills\SkillNameFilter;
use App\Services\Settings\CandidateVisibility;
use App\Support\Jobs\SearchTerms;
use Illuminate\Database\Eloquent\Builder;

final class CandidateKeywords
{
    private const PROFESSIONS = ['data->profession', 'data->additional_professions'];

    public static function match(Builder $candidate, string $term, Company $company, bool $phrase = false): void
    {
        $terms = $phrase ? [$term] : SearchTerms::expand($term);
        $skill = new Skill;
        $skills = Skill::query()->visibleForDiscovery()->select($skill->getQualifiedKeyName());
        if ($phrase) {
            BooleanSearch::whereContainsAny($skills, [$skill->qualifyColumn('name')], $terms);
        } else {
            SkillNameFilter::apply($skills, $terms);
        }
        $user = $candidate->getModel();
        BooleanSearch::whereContainsAny($candidate, [$user->qualifyColumn('name')], $terms);
        $candidate->orWhere(fn (Builder $contact) => CandidateVisibility::whereField($contact, 'email', $company)
            ->where(fn (Builder $visibleEmail) => $visibleEmail
                ->whereHas('careerProfile', fn (Builder $career) => BooleanSearch::whereContains($career, 'data->contact_email', $term))
                ->orWhere(fn (Builder $fallback) => BooleanSearch::whereContains($fallback, $user->qualifyColumn('email'), $term)
                    ->whereDoesntHave('careerProfile', fn (Builder $career) => $career->whereNotNull('data->contact_email')))));
        $candidate->orWhere(static fn (Builder $catalog) => CandidateOccupations::byText($catalog, $term))
            ->orWhereHas('skills', static fn (Builder $linked) => $linked->whereIn($skill->getQualifiedKeyName(), $skills))
            ->orWhereHas('careerProfile', static fn (Builder $profile) => BooleanSearch::whereContainsAny($profile, ['data->headline', ...self::PROFESSIONS, 'data->specialization'], $terms));
    }

    public static function profession(Builder $candidate, string $term): void
    {
        $terms = SearchTerms::expand($term);
        $candidate->where(static fn (Builder $match) => $match
            ->whereHas('careerProfile', static fn (Builder $profile) => BooleanSearch::whereContainsAny($profile, self::PROFESSIONS, $terms))
            ->orWhere(static fn (Builder $catalog) => CandidateOccupations::byText($catalog, $term, lpkOnly: true)));
    }
}
