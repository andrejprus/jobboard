<?php

namespace App\Filters\Candidates;

use App\Filters\BooleanSearch;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\Skills\Skill;
use App\Queries\Skills\SkillNameFilter;
use App\Services\Settings\CandidateVisibility;
use App\Support\Jobs\SearchTerms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class CandidateKeywords
{
    private const PROFESSIONS = ['data->profession', 'data->additional_professions'];

    public static function match(Builder $candidate, string $term, Company $company, bool $phrase = false): void
    {
        $terms = $phrase ? [$term] : SearchTerms::expand($term);
        $skills = Skill::query()->select('id');
        if ($phrase) {
            BooleanSearch::whereContainsAny($skills, ['skills.name'], $terms);
        } else {
            SkillNameFilter::apply($skills, $terms);
        }
        $profiles = Profile::query()->select('user_id');
        BooleanSearch::whereContainsAny($profiles, ['data->headline', ...self::PROFESSIONS, 'data->specialization'], $terms);

        BooleanSearch::whereContainsAny($candidate, ['users.name'], $terms);
        $candidate->orWhere(fn (Builder $contact) => CandidateVisibility::whereField($contact, 'email', $company)
            ->where(fn (Builder $visibleEmail) => $visibleEmail
                ->whereHas('careerProfile', fn (Builder $career) => BooleanSearch::whereContains($career, 'data->contact_email', $term))
                ->orWhere(fn (Builder $fallback) => BooleanSearch::whereContains($fallback, 'users.email', $term)
                    ->whereDoesntHave('careerProfile', fn (Builder $career) => $career->whereNotNull('data->contact_email')))));
        $candidate->orWhereIn('users.id', fn (QueryBuilder $links) => $links->from('skill_user')
            ->select('user_id')->whereIn('skill_id', $skills))
            ->orWhereIn('users.id', $profiles);
    }

    public static function profession(Builder $candidate, string $term): void
    {
        $terms = SearchTerms::expand($term);
        $profiles = Profile::query()->select('user_id');
        BooleanSearch::whereContainsAny($profiles, self::PROFESSIONS, $terms);
        $candidate->whereIn('users.id', $profiles);
    }
}
