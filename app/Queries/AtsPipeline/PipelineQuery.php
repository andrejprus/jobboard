<?php

namespace App\Queries\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Filters\BooleanSearch;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\Interviews\InterviewQuery;
use App\Services\Applications\ApplicationDocuments;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\Avatars\AvatarUrls;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class PipelineQuery
{
    public function __construct(private readonly InterviewQuery $interviews) {}

    /** @return LengthAwarePaginator<int, Application> */
    public function applications(RecruitmentScope $scope, array $filters): LengthAwarePaginator
    {
        $query = ApplicationQuery::cards($scope);
        if (! empty($filters['job_id'])) {
            $query->where((new Application)->qualifyColumn('job_id'), $filters['job_id']);
        }
        if (! empty($filters['search'])) {
            $query->whereHas('user', fn ($user) => BooleanSearch::whereContains($user, 'name', $filters['search']));
        }

        return $query->latest((new Application)->qualifyColumn('created_at'))->orderByDesc((new Application)->qualifyColumn('id'))->paginate((int) ($filters['per_page'] ?? 20), page: (int) ($filters['page'] ?? 1));
    }

    public function details(RecruitmentScope $scope, int $application): array
    {
        $record = ApplicationQuery::cards($scope)
            ->with(['recruitmentCase:id,application_id,closing_reason_reference_id', 'recruitmentCase.closingReason:id,code,name,labels'])
            ->findOrFail($application);
        $notesVisible = $scope->can(CompanyAccess::NOTES_VIEW);
        $canManage = $scope->can(CompanyAccess::APPLICATIONS_MANAGE);
        $notes = $notesVisible
            ? $record->recruitmentNotes()->latest('id')
                ->limit(100)->get(['id', 'author_id', 'body', 'body_document', 'created_at'])
            : [];
        $history = $record->stageTransitions()->where('company_id', $scope->company->id)
            ->with('closingReason:id,code,name,labels')->latest('id')->limit(100)
            ->get(['id', 'actor_id', 'from_stage', 'to_stage', 'public_status', 'created_at', 'closing_reason_reference_id']);

        $people = User::query()->whereKey(collect($notes)->pluck('author_id')->merge($history->pluck('actor_id'))->filter()->unique()->all())
            ->get(explode(',', AvatarUrls::CONTACT_COLUMNS))->keyBy('id');
        foreach ($notes as $note) {
            $author = $people->get($note->author_id);
            $note->setAttribute('author', $author ? AvatarUrls::identity($author) : null);
        }
        foreach ($history as $step) {
            $actor = $people->get($step->actor_id);
            $step->setAttribute('actor', $actor ? AvatarUrls::identity($actor) : null);
        }

        $locale = app()->getLocale();
        $this->localizeReason($record, $record->recruitmentCase?->closingReason, $locale);
        $history->each(fn (RecruitmentStageTransition $step) => $this->localizeReason($step, $step->closingReason, $locale));

        return [
            'application' => $record,
            'has_resume' => ApplicationDocuments::isResumePath((string) $record->resume_path),
            'notes' => $notes,
            'history' => $history,
            'professional_profile' => $this->professionalProfile($scope, $record),
            'interviews' => $this->interviews->upcomingForApplication($scope, $record->id),
            'can_manage' => $canManage,
            'can_write_notes' => $notesVisible && $canManage,
            'can_score' => $scope->can(CompanyAccess::SCORECARDS_WRITE),
            'can_view_offers' => $scope->can(CompanyAccess::OFFERS_VIEW),
        ];
    }

    private function professionalProfile(RecruitmentScope $scope, Application $record): ?array
    {
        $visible = CandidateVisibility::query($scope->company)->whereKey($record->user_id)->select((new User)->qualifyColumn('id'));
        $profile = CandidateVisibility::withApplicationContext($visible, $scope->company)->with('settings:user_id,data')->first();
        if (! $profile instanceof User) {
            return null;
        }

        $work = in_array('work_history', CandidateVisibility::fieldsFor($profile, $scope->company), true)
            ? ProfileEntry::query()->whereBelongsTo($profile, 'user')->where('type', 'work')
                ->orderBy('sort_order')->orderByDesc('id')->limit(10)->get(['id', 'data'])
                ->map(fn (ProfileEntry $entry) => ['id' => $entry->id, ...Arr::only($entry->data ?? [], ['position', 'company', 'starts_at', 'ends_at', 'current'])])->all()
            : [];

        $skills = $profile->skills()->orderBy((new Skill)->qualifyColumn('id'))->limit(50)->get([(new Skill)->qualifyColumn('id'), (new Skill)->qualifyColumn('name')]);

        return ['skills' => $skills->map->only(['id', 'name'])->all(), 'work_history' => $work];
    }

    private function localizeReason(Application|RecruitmentStageTransition $record, ?ReferenceEntry $reason, string $locale): void
    {
        if ($reason !== null) {
            $record->setAttribute('closing_reason_code', $reason->code);
            $record->setAttribute('closing_reason_name', ReferenceCatalog::label($reason, $locale));
        }
    }

    public function board(RecruitmentScope $scope, array $filters): array
    {
        $query = ApplicationQuery::cards($scope)
            ->when(! empty($filters['job_id']), fn ($query) => $query->where((new Application)->qualifyColumn('job_id'), $filters['job_id']));
        $stages = RecruitmentStage::forCompany($scope->company->id);
        $stageCounts = $this->stageCounts($scope, $stages, $filters['job_id'] ?? null);

        $stageCards = $query->latest((new Application)->qualifyColumn('created_at'))->orderByDesc((new Application)->qualifyColumn('id'))
            ->paginate(60, page: (int) ($filters['page'] ?? 1));

        $cards = $stageCards->getCollection()
            ->groupBy(fn (Application $application) => RecruitmentStage::boardKey($application, $stages));

        return [
            'stages' => $stages->push([
                'key' => RecruitmentStage::WITHDRAWN_COLUMN,
                'name' => __('enums.application_status.withdrawn.label'),
                'public_status' => ApplicationStatus::Withdrawn,
            ]),
            'counts' => $stageCounts, 'cards' => $cards, 'page' => $stageCards,
            'can_manage_stages' => $scope->can(CompanyAccess::STAGES_MANAGE),
            'can_move_cards' => $scope->can(CompanyAccess::APPLICATIONS_MANAGE),
        ];
    }

    /**
     * @param  Collection<int, array{key: string, name: string, public_status: ?ApplicationStatus}>  $stages
     * @return Collection<string, int>
     */
    private function stageCounts(RecruitmentScope $scope, Collection $stages, ?int $jobId): Collection
    {
        $application = new Application;
        $applicationKey = $application->getQualifiedKeyName();
        $status = $application->qualifyColumn('status');
        $withdrawnAt = $application->qualifyColumn('withdrawn_at');
        $allowed = $scope->applications()->when($jobId !== null, fn (Builder $allowed) => $allowed->where('job_id', $jobId))
            ->select($applicationKey);
        $fallbackStages = $stages->filter(fn (array $stage) => $stage['public_status'] !== null)->unique('public_status')->keyBy('key');
        $first = $stages->first()['key'];
        $laterStatuses = $fallbackStages->except($first)->pluck('public_status')->all();
        $counts = [];
        $aliases = [];
        foreach ($stages as $position => $stage) {
            $key = $stage['key'];
            $alias = 'stage_total_'.$position;
            $aliases[$key] = $alias;
            $counts['applications as '.$alias] = static fn (Builder $applications) => $applications
                ->whereIn($applicationKey, $allowed)->whereNull($withdrawnAt)
                ->where(static fn (Builder $match) => $match
                    ->whereHas('recruitmentCase', static fn (Builder $case) => $case->where('stage_key', $key)
                        ->where('public_status', '<>', ApplicationStatus::Withdrawn))
                    ->when($key === $first || $fallbackStages->has($key), static fn (Builder $options) => $options
                        ->orWhere(static fn (Builder $legacy) => $legacy->doesntHave('recruitmentCase')
                            ->where($status, '<>', ApplicationStatus::Withdrawn)
                            ->when($key === $first, static fn (Builder $unmapped) => $unmapped->whereNotIn($status, $laterStatuses),
                                static fn (Builder $mapped) => $mapped->where($status, $stage['public_status'])))));
        }
        $aliases[RecruitmentStage::WITHDRAWN_COLUMN] = 'withdrawn_total';
        $counts['applications as withdrawn_total'] = static fn (Builder $applications) => $applications
            ->whereIn($applicationKey, $allowed)->where(static fn (Builder $match) => $match
            ->whereNotNull($withdrawnAt)->orWhereRelation('recruitmentCase', 'public_status', ApplicationStatus::Withdrawn)
            ->orWhere(static fn (Builder $legacy) => $legacy->doesntHave('recruitmentCase')->where($status, ApplicationStatus::Withdrawn)));
        $record = Company::query()->whereKey($scope->company->id)->select('id')->withCount($counts)->firstOrFail();

        return collect($aliases)->map(static fn (string $alias): int => (int) $record->getAttribute($alias));
    }
}
