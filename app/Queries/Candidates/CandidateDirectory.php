<?php

namespace App\Queries\Candidates;

use App\Filters\BooleanSearch;
use App\Filters\CandidateMatching\DirectoryPreferenceFilters;
use App\Filters\Geography\LocationFilters;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CandidateMatching\CandidateMatchEvidence;
use App\Services\CandidateProfiles\CandidateVisibility;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class CandidateDirectory
{
    public function paginate(Company $company, array $data, array $location, int $page): LengthAwarePaginator
    {
        $query = LocationFilters::candidates(CandidateVisibility::query($company), $location)->with(['skills', 'settings', 'careerProfile']);

        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            BooleanSearch::apply($query, $search, function (Builder $q, string $term) {
                BooleanSearch::whereContains($q, 'users.name', $term);
                $q->orWhere(fn (Builder $contact) => BooleanSearch::whereContains($contact, 'users.email', $term)
                    ->whereHas('settings', fn (Builder $settings) => $settings->where('data->show_contact_to_employers', true)));
                $q->orWhereHas('skills', fn (Builder $s) => BooleanSearch::whereContains($s, 'skills.name', $term));
                $q->orWhereHas('careerProfile', function (Builder $profile) use ($term): void {
                    BooleanSearch::whereContains($profile, 'data->headline', $term);
                    BooleanSearch::whereContains($profile, 'data->profession', $term, 'or');
                    BooleanSearch::whereContains($profile, 'data->specialization', $term, 'or');
                });
            });
        }

        foreach (['profession', 'country', 'city', 'qualification'] as $field) {
            if (isset($data[$field])) {
                $query->whereHas('careerProfile', fn (Builder $profile) => BooleanSearch::whereContains($profile, 'data->'.$field, $data[$field]));
            }
        }
        if (isset($data['experience'])) {
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile->where('data->experience_years', '>=', (float) $data['experience']));
        }
        foreach (['language' => ['language', 'language'], 'education' => ['education', 'education_level'], 'certificate' => ['certificate', 'name']] as $filter => [$type, $field]) {
            if (isset($data[$filter])) {
                $query->whereHas('careerEntries', fn (Builder $entry) => BooleanSearch::whereContains(
                    $entry->where('type', $type), 'data->'.$field, $data[$filter],
                ));
            }
        }
        DirectoryPreferenceFilters::apply($query, $data);

        $skillIds = array_values(array_unique(array_map(intval(...), $data['skills'] ?? [])));
        if ($skillIds !== []) {
            $query->whereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skillIds))
                ->withCount(['skills' => fn (Builder $q) => $q->whereIn('skills.id', $skillIds)])
                ->orderByDesc('skills_count');
        }

        return $query->orderBy('users.name')->orderBy('users.id')->paginate(15, page: $page);
    }

    public function matching(Company $company, JobListing $job, int $page): LengthAwarePaginator
    {
        $skillIds = $job->skills->modelKeys();
        $hasStructuredRequirements = array_filter($job->matching_requirements ?? [], fn ($value) => $value !== null && $value !== []) !== [];

        return CandidateVisibility::query($company)
            ->when(! $hasStructuredRequirements, fn (Builder $query) => $query->whereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skillIds)))
            ->with(['skills', 'settings', 'careerProfile', 'careerEntries'])
            ->withCount(['skills' => fn (Builder $q) => $q->whereIn('skills.id', $skillIds)])
            ->orderByDesc('skills_count')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate(15, page: $page)
            ->through(fn (User $candidate) => $candidate->setRelation('matchEvidence', CandidateMatchEvidence::calculate($job, $candidate)));
    }

    public function job(string|int $id, bool $withRequirements = false): JobListing
    {
        $relations = $withRequirements ? ['skills', 'company', 'jobFormDetails'] : ['company'];

        return JobListing::with($relations)->findOrFail($id);
    }

    public function details(?Company $company, int $candidate, ?User $actor = null): User
    {
        $profile = CandidateVisibility::query($company)->with(['settings', 'skills', 'careerProfile', 'careerEntries'])->findOrFail($candidate);
        if ($actor && $company && CompanyAccess::hasAbility($actor, $company, CompanyAccess::APPLICATIONS_VIEW)) {
            $applications = $profile->applications()->whereHas('job', fn (Builder $job) => $job
                ->where('company_id', $company->id)->when(CompanyAccess::isAssignedOnly($actor, $company),
                    fn (Builder $work) => $work->whereIn('id', CompanyAccess::assignedJobIds($actor, $company))))
                ->with('job:id,title')->latest()->limit(30)->get(['id', 'job_id', 'status', 'withdrawn_at', 'created_at']);
            $profile->setRelation('companyApplications', $applications);
        }

        return $profile;
    }
}
