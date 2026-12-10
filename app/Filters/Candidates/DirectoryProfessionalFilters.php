<?php

namespace App\Filters\Candidates;

use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Resumes\ResumeGrant;
use App\Rules\CandidateProfiles\ValidLanguageLevel;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;

final class DirectoryProfessionalFilters
{
    public const SKILL_LEVELS = ['beginner', 'intermediate', 'advanced', 'expert'];

    public static function apply(Builder $candidates, Company $company, array $filters): void
    {
        foreach (['headline', 'specialization'] as $field) {
            if (isset($filters[$field])) {
                $candidates->whereHas('careerProfile', fn (Builder $profile) => BooleanSearch::whereContainsAny($profile, ['data->'.$field], [$filters[$field]]));
            }
        }
        if (isset($filters['updated_since'])) {
            $candidates->whereHas('careerProfile', fn (Builder $profile) => $profile->where('updated_at', '>=', $filters['updated_since'].' 00:00:00'));
        }
        if (isset($filters['experience']) || isset($filters['experience_max'])) {
            CandidateVisibility::whereField($candidates, 'work_history', $company);
            $candidates->whereHas('careerProfile', fn (Builder $profile) => $profile
                ->when(isset($filters['experience']), fn (Builder $query) => $query->whereRaw("CAST(json_extract(data, '$.experience_years') AS REAL) >= CAST(? AS REAL)", [$filters['experience']]))
                ->when(isset($filters['experience_max']), fn (Builder $query) => $query->whereRaw("CAST(json_extract(data, '$.experience_years') AS REAL) <= CAST(? AS REAL)", [$filters['experience_max']])));
        }
        if (isset($filters['skill_level'])) {
            $levels = array_slice(self::SKILL_LEVELS, (int) array_search($filters['skill_level'], self::SKILL_LEVELS, true));
            $candidates->whereHas('careerEntries', fn (Builder $entry) => $entry->where('type', 'skill')
                ->whereIn('data->proficiency', $levels)
                ->when(! empty($filters['skills']), fn (Builder $entry) => $entry->whereIn('data->skill_id', array_map(intval(...), $filters['skills']))));
        }
        if (isset($filters['has_portfolio'])) {
            CandidateVisibility::whereField($candidates, 'portfolio', $company);
            $candidates->has('careerEntries', $filters['has_portfolio'] ? '>=' : '<', 1, 'and', fn (Builder $entry) => $entry
                ->where('type', 'portfolio')->whereIn('data->visibility', ['public', 'employers']));
        }
        if (isset($filters['has_resume'])) {
            CandidateVisibility::whereField($candidates, 'resume', $company);
            $grants = ResumeGrant::query()->availableTo($company)
                ->whereHas('version.resume', fn (Builder $resume) => $resume->whereColumn('candidate_resumes.user_id', 'users.id'))
                ->selectRaw('1');
            $candidates->whereExists($grants->toBase(), 'and', ! $filters['has_resume']);
        }
    }

    public static function languageLevel(Builder $entry, ?string $level): void
    {
        if ($level !== null) {
            $levels = array_slice(ValidLanguageLevel::LEVELS, (int) array_search($level, ValidLanguageLevel::LEVELS, true));
            $entry->whereIn('data->proficiency', array_unique([...$levels, ...array_map(strtolower(...), $levels)]));
        }
    }
}
