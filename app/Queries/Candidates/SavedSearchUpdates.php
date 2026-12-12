<?php

namespace App\Queries\Candidates;

use App\Enums\SavedSearches\SavedSearchKind;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\ResumeAlert;
use App\Models\Users\User;
use App\Queries\Jobs\JobDiscovery;
use App\Rules\Candidates\CandidateSearchFilters;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\RuleSet;

final readonly class SavedSearchUpdates
{
    public function __construct(private CandidateDirectory $directory) {}

    /** @return Builder<User> */
    public function recipients(): Builder
    {
        return User::query()->searchIndexable()->where(static fn (Builder $either) => $either
            ->where(static fn (Builder $candidates) => $candidates->candidates()->whereHas('savedSearches',
                static fn (Builder $saved) => $saved->where('search_kind', SavedSearchKind::Jobs)))
            ->orWhere(static fn (Builder $employers) => $employers->employers()->whereHas('resumeAlerts',
                static fn (Builder $alerts) => $alerts->whereNotNull('company_id'))))
            ->with(['settings', 'searchDeliveries']);
    }

    /** @return Builder<Company> */
    public function companies(User $actor): Builder
    {
        return Company::query()
            ->when(! Gate::forUser($actor)->allows('candidates.search'), static fn (Builder $companies) => $companies->whereKey([]))
            ->whereIn('id', CompanyAccess::permittedCompanyIds($actor, CompanyAccess::CANDIDATES_SEARCH))
            ->whereIn('id', ResumeAlert::query()->whereBelongsTo($actor, 'user')->select('company_id'));
    }

    public function found(User $recipient, ?Company $company, CarbonImmutable $since, CarbonImmutable $until): bool
    {
        if ($company === null) {
            $job = new JobListing;

            return JobDiscovery::savedMatches($recipient)->publishedSince($since)
                ->where(static fn (Builder $q) => $q->where($job->qualifyColumn('published_at'), '<', $until)
                    ->orWhere(static fn (Builder $legacy) => $legacy->whereNull($job->qualifyColumn('published_at'))
                        ->where($job->qualifyColumn('created_at'), '<', $until)))
                ->reorder()->exists();
        }

        $scope = new RecruitmentScope($company, $recipient);
        $rules = CandidateSearchFilters::rules();
        foreach (CandidateWorkspace::searches($scope)->lazyById(50) as $alert) {
            $stored = $alert->search_criteria;
            if (! is_array($stored) || $stored === [] || array_diff_key($stored, $rules) !== []) {
                continue;
            }

            try {
                $filters = RuleSet::from($rules)->validate($stored);
                $location = CandidateSearchFilters::resolve($filters);
            } catch (ValidationException) {
                continue;
            }
            $start = $since->max($alert->created_at);
            if ($this->directory->filtered($company, CandidateSearchFilters::normalized($filters), $location)
                ->whereHas('careerProfile', static fn (Builder $profile) => $profile
                    ->where('updated_at', '>=', $start)->where('updated_at', '<', $until))
                ->reorder()->exists()) {
                return true;
            }
        }

        return false;
    }
}
