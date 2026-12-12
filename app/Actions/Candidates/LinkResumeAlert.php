<?php

namespace App\Actions\Candidates;

use App\Models\Notifications\ResumeAlert;
use App\Models\Skills\Skill;
use App\Rules\BatchedIds;
use App\Rules\Candidates\CandidateSearchFilters;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LinkResumeAlert
{
    /** An unscoped personal filter never acquires access to a company implicitly. */
    public function run(RecruitmentScope $scope, int $id): ResumeAlert
    {
        return DB::transaction(static function () use ($scope, $id): ResumeAlert {
            abort_unless($scope->can(CompanyAccess::CANDIDATES_SEARCH), 403);
            $alert = ResumeAlert::query()->whereBelongsTo($scope->actor, 'user')
                ->where(static fn (Builder $allowed) => $allowed->whereNull('company_id')->orWhere('company_id', $scope->company->id))
                ->lockForUpdate()->findOrFail($id);
            if ($alert->company_id !== null) {
                return $alert;
            }

            $criteria = $alert->search_criteria ?? [];
            if (filled($alert->keywords)) {
                if (filled($criteria['search'] ?? null) && $alert->keywords !== $criteria['search']) {
                    throw ValidationException::withMessages(['keywords' => __('candidate_search.alert_mismatch')]);
                }
                $criteria['search'] = $alert->keywords;
            }
            if (array_filter($criteria, filled(...)) === [] || array_diff_key($criteria, CandidateSearchFilters::rules()) !== []) {
                throw ValidationException::withMessages(['search_criteria' => __('validation.required', ['attribute' => __('validation.attributes.search')])]);
            }
            $filters = CandidateSearchFilters::validated($criteria);
            if (BatchedIds::missing($filters['skills'] ?? [], Skill::query()->visibleForDiscovery()) !== []) {
                throw ValidationException::withMessages(['skills' => __('validation.exists', ['attribute' => __('validation.attributes.skills')])]);
            }

            $alert->company()->associate($scope->company);
            $alert->search_criteria = $filters;
            $alert->keywords = null;
            $alert->save();

            return $alert;
        }, attempts: 3);
    }
}
