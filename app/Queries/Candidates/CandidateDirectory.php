<?php

namespace App\Queries\Candidates;

use App\Filters\BooleanSearch;
use App\Filters\CandidateMatching\DirectoryPreferenceFilters;
use App\Filters\Candidates\CandidateBooleanQuery;
use App\Filters\Candidates\CandidateKeywords;
use App\Filters\Candidates\DirectoryProfessionalFilters;
use App\Filters\Geography\LocationFilters;
use App\Models\Companies\Company;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\CandidateMatching\CandidateMatchEvidence;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Messaging\ChatBlocks;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

final class CandidateDirectory
{
    private const LIST_RELATIONS = ['skills:id,name', 'settings:user_id,data', 'careerProfile:user_id,data'];

    public function __construct(private readonly CandidateInvitationJobs $invitationJobs) {}

    /** @return LengthAwarePaginator<int, User> */
    public function search(RecruitmentScope $scope, array $data, array $location, int $page): LengthAwarePaginator
    {
        $results = $this->paginate($scope->company, $data, $location, $page);
        $ids = $results->getCollection()->pluck((new User)->getKeyName())->all();
        if ($ids === []) {
            return $results;
        }

        $favorites = CandidateWorkspace::favorites($scope)->whereIn('candidate_id', $ids)->pluck('candidate_id')->flip();
        $blocked = array_fill_keys(ChatBlocks::blockedContacts($scope->actor->id, $ids), true);
        $canMessage = Gate::forUser($scope->actor)->allows('messages.own');
        $canInvite = $this->invitationJobs->canInvite($scope);
        $skillIds = array_fill_keys($data['skills'] ?? [], true);

        return $results->through(function (User $candidate) use ($favorites, $blocked, $canInvite, $canMessage, $skillIds): User {
            $contactAllowed = ! isset($blocked[$candidate->id]);

            return $candidate->setRelation('searchCard', [
                'actions' => ['is_favorite' => $favorites->has($candidate->id), 'can_message' => $contactAllowed && $canMessage,
                    'can_invite' => $contactAllowed && $canInvite],
                'matched_skill_ids' => array_values(array_filter($candidate->skills->modelKeys(), fn (int $id) => isset($skillIds[$id]))),
            ]);
        });
    }

    /**
     * @param  Builder<*>|null  $favoriteIds
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(Company $company, array $data, array $location, int $page, ?Builder $favoriteIds = null): LengthAwarePaginator
    {
        return $this->filtered($company, $data, $location, $favoriteIds)->paginate(15, page: $page)
            ->through(fn (User $candidate) => $candidate->setRelation('visibleFields', CandidateVisibility::fieldsFor($candidate, $company)));
    }

    /**
     * @param  Builder<*>|null  $favoriteIds
     * @return Builder<User>
     */
    public function filtered(Company $company, array $data, array $location, ?Builder $favoriteIds = null): Builder
    {
        $query = CandidateVisibility::withApplicationContext(
            LocationFilters::candidates(CandidateVisibility::query($company), $location ?: LocationFilters::resolve([]))
                ->select([(new User)->qualifyColumn('id'), (new User)->qualifyColumn('name'), (new User)->qualifyColumn('email'), (new User)->qualifyColumn('is_demo'), (new User)->qualifyColumn('avatar_asset_id')])->with(self::LIST_RELATIONS),
            $company,
        );
        if ($favoriteIds !== null) {
            $query->whereIn((new User)->qualifyColumn('id'), $favoriteIds);
        }
        if (isset($data['compare_ids'])) {
            $query->whereKey($data['compare_ids']);
        }

        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $match = fn (Builder $matches, string $term, bool $phrase = false) => CandidateKeywords::match($matches, $term, $company, $phrase);
            match ($data['search_mode'] ?? null) {
                'boolean' => CandidateBooleanQuery::apply($query, CandidateBooleanQuery::parse($search), $match),
                'keyword' => $query->where(fn (Builder $matches) => $match($matches, $search)),
                default => BooleanSearch::apply($query, $search, $match),
            };
        }
        if (isset($data['profession'])) {
            CandidateKeywords::profession($query, $data['profession']);
        }
        if (isset($data['profession_code'])) {
            $code = $data['profession_code'];
            $labels = self::legacyCatalogValues('professions', $code);
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile
                ->where('data->profession_code', $code)
                ->orWhereJsonContains('data->additional_profession_codes', $code)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('data->profession_code')->whereIn('data->profession', $labels))
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('data->additional_profession_codes')
                    ->where(fn (Builder $legacy) => BooleanSearch::whereContainsAny($legacy, ['data->additional_professions'], $labels))));
        }

        foreach (['country', 'city', 'qualification'] as $field) {
            if (isset($data[$field])) {
                $query->whereHas('careerProfile', fn (Builder $profile) => BooleanSearch::whereContains($profile, 'data->'.$field, $data[$field]));
            }
        }
        DirectoryProfessionalFilters::apply($query, $company, $data);
        if (isset($data['experience_level_code'])) {
            $code = $data['experience_level_code'];
            $labels = self::legacyCatalogValues('experience_levels', $code);
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile->where('data->experience_level_code', $code)
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('data->experience_level_code')->whereIn('data->qualification', $labels)));
        }
        if (isset($data['education']) || isset($data['education_level_code']) || isset($data['certificate'])) {
            CandidateVisibility::whereField($query, 'education', $company);
        }
        foreach (['education' => ['education', ['education_level', 'degree', 'field_of_study']], 'certificate' => ['certificate', ['name', 'issuer']]] as $filter => [$type, $fields]) {
            if (isset($data[$filter])) {
                $query->whereHas('careerEntries', fn (Builder $entry) => BooleanSearch::whereContainsAny(
                    $entry->where('type', $type), array_map(fn (string $field) => 'data->'.$field, $fields), [$data[$filter]],
                ));
            }
        }
        foreach (['language_code' => ['language', 'languages', ['language']], 'education_level_code' => ['education', 'education_levels', ['education_level', 'degree']]] as $filter => [$type, $kind, $legacyFields]) {
            if (isset($data[$filter])) {
                $code = $data[$filter];
                $labels = self::legacyCatalogValues($kind, $code);
                $query->whereHas('careerEntries', function (Builder $entry) use ($type, $filter, $code, $labels, $legacyFields, $data): void {
                    $entry->where('type', $type)->where(fn (Builder $values) => $values->where('data->'.$filter, $code)
                        ->orWhere(fn (Builder $legacy) => $legacy->whereNull('data->'.$filter)
                            ->where(function (Builder $matches) use ($legacyFields, $labels): void {
                                foreach ($legacyFields as $field) {
                                    $matches->orWhereIn('data->'.$field, $labels);
                                }
                            })));
                    if ($type === 'language') {
                        DirectoryProfessionalFilters::languageLevel($entry, $data['language_level'] ?? null);
                    }
                });
            }
        }
        if (isset($data['language']) || (! isset($data['language_code']) && isset($data['language_level']))) {
            $query->whereHas('careerEntries', function (Builder $entry) use ($data): void {
                $entry->where('type', 'language');
                if (isset($data['language'])) {
                    BooleanSearch::whereContainsAny($entry, ['data->language', 'data->language_code'], [$data['language']]);
                    DirectoryProfessionalFilters::languageLevel($entry, $data['language_level'] ?? null);
                } else {
                    DirectoryProfessionalFilters::languageLevel($entry, $data['language_level']);
                }
            });
        }
        $preferences = isset($data['work_format_code']) ? ['work_format' => $data['work_format_code']] + $data : $data;
        if (isset($preferences['salary_max'])) {
            CandidateVisibility::whereField($query, 'salary_expectations', $company);
        }
        DirectoryPreferenceFilters::apply($query, $preferences);

        $skillIds = array_values(array_unique(array_map(intval(...), $data['skills'] ?? [])));
        if ($skillIds !== []) {
            $query->whereHas('skills', fn (Builder $q) => $q->whereIn((new Skill)->qualifyColumn('id'), $skillIds))
                ->withCount(['skills' => fn (Builder $q) => $q->whereIn((new Skill)->qualifyColumn('id'), $skillIds)])
                ->orderByDesc('skills_count');
        }

        return $query->orderBy((new User)->qualifyColumn('name'))->orderBy((new User)->qualifyColumn('id'));
    }

    private static function legacyCatalogValues(string $kind, string $code): array
    {
        $reference = ReferenceEntry::query()->where(['kind' => $kind, 'code' => $code, 'active' => true])->first(['name', 'labels']);
        $labels = json_decode($reference->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);

        return array_values(array_unique(array_filter([$code, $reference?->name, ...array_values($labels)])));
    }

    /** @return LengthAwarePaginator<int, User> */
    public function matching(Company $company, JobListing $job, int $page): LengthAwarePaginator
    {
        $skillIds = $job->skills->modelKeys();
        $requirements = $job->matching_requirements ?? [];
        $hasStructuredRequirements = array_any($requirements, static fn ($value): bool => $value !== null && $value !== []);
        $evidence = [];
        if (! empty($requirements['education_level'])) {
            $evidence[] = 'education';
        }
        if (! empty($requirements['language']) && ! empty($requirements['language_level'])) {
            $evidence[] = 'language';
        }

        $query = CandidateVisibility::withApplicationContext(
            CandidateVisibility::query($company)
                ->when(! $hasStructuredRequirements, fn (Builder $query) => $query->whereHas('skills', fn (Builder $q) => $q->whereIn((new Skill)->qualifyColumn('id'), $skillIds)))
                ->select([(new User)->qualifyColumn('id'), (new User)->qualifyColumn('name'), (new User)->qualifyColumn('email'), (new User)->qualifyColumn('is_demo'), (new User)->qualifyColumn('avatar_asset_id')])->with(self::LIST_RELATIONS),
            $company,
        );

        return $query
            ->when($evidence !== [], fn (Builder $query) => $query->with(['careerEntries' => fn ($entries) => $entries
                ->whereIn('type', $evidence)->select(['id', 'user_id', 'type', 'data'])]))
            ->withCount(['skills' => fn (Builder $q) => $q->whereIn((new Skill)->qualifyColumn('id'), $skillIds)])
            ->orderByDesc('skills_count')
            ->orderBy((new User)->qualifyColumn('name'))
            ->orderBy((new User)->qualifyColumn('id'))
            ->paginate(15, page: $page)
            ->through(function (User $candidate) use ($company, $job): User {
                $fields = CandidateVisibility::fieldsFor($candidate, $company);

                return $candidate->setRelation('visibleFields', $fields)
                    ->setRelation('matchEvidence', CandidateMatchEvidence::calculate($job, $candidate, $fields));
            });
    }

    public function job(string|int $id, bool $withRequirements = false): JobListing
    {
        $relations = $withRequirements ? ['skills', 'company', 'jobFormDetails'] : ['company'];

        return JobListing::with($relations)->findOrFail($id);
    }

    public function details(?Company $company, int $candidate, ?User $actor = null): User
    {
        $query = CandidateVisibility::forCandidate($company, $candidate, $actor)->select([(new User)->qualifyColumn('id'), (new User)->qualifyColumn('name'), (new User)->qualifyColumn('email'), (new User)->qualifyColumn('is_demo'), (new User)->qualifyColumn('avatar_asset_id')])->with(self::LIST_RELATIONS);
        if ($company !== null) {
            CandidateVisibility::withApplicationContext($query, $company);
        }
        $profile = $query->firstOrFail();
        $fields = CandidateVisibility::fieldsFor($profile, $company);
        $profile->setRelation('visibleFields', $fields);
        $portfolioVisibility = $company === null ? ['public'] : ['public', 'employers'];
        $types = ['language', 'skill'];
        if (in_array('work_history', $fields, true)) {
            $types[] = 'work';
        }
        if (in_array('education', $fields, true)) {
            array_push($types, 'education', 'certificate');
        }
        if (in_array('portfolio', $fields, true)) {
            $types[] = 'portfolio';
        }
        $entries = $profile->careerEntries()->whereIn('type', $types)
            ->where(fn (Builder $entries) => $entries->where('type', '!=', 'portfolio')->orWhereIn('data->visibility', $portfolioVisibility))
            ->get(['id', 'user_id', 'type', 'data', 'sort_order']);
        $profile->setRelation('careerEntries', $entries);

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
