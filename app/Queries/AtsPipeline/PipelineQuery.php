<?php

namespace App\Queries\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Filters\BooleanSearch;
use App\Models\Applications\Application;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\Interviews\InterviewQuery;
use App\Services\Applications\ApplicationDocuments;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class PipelineQuery
{
    public function __construct(private readonly InterviewQuery $interviews) {}

    /** @return LengthAwarePaginator<int, Application> */
    public function applications(RecruitmentScope $scope, array $filters): LengthAwarePaginator
    {
        $query = ApplicationQuery::cards($scope);
        if (! empty($filters['job_id'])) {
            $query->where('applications.job_id', $filters['job_id']);
        }
        if (! empty($filters['search'])) {
            $query->whereHas('user', fn ($user) => BooleanSearch::whereContains($user, 'name', $filters['search']));
        }

        return $query->latest('applications.created_at')->orderByDesc('applications.id')->paginate((int) ($filters['per_page'] ?? 20), page: (int) ($filters['page'] ?? 1));
    }

    public function details(RecruitmentScope $scope, int $application): array
    {
        $record = ApplicationQuery::cards($scope)
            ->leftJoin('reference_entries as closing_reference', 'closing_reference.id', '=', 'cases.closing_reason_reference_id')
            ->addSelect(['closing_reference.code as closing_reason_code', 'closing_reference.name as closing_reason_name', 'closing_reference.labels as closing_reason_labels'])
            ->findOrFail($application);
        $notesVisible = $scope->can(CompanyAccess::NOTES_VIEW);
        $canManage = $scope->can(CompanyAccess::APPLICATIONS_MANAGE);
        $notes = $notesVisible
            ? DB::table('recruitment_notes')->where('application_id', $record->id)->latest('id')
                ->limit(100)->get(['id', 'author_id', 'body', 'body_document', 'created_at'])
            : [];
        $history = DB::table('recruitment_stage_transitions as steps')
            ->leftJoin('reference_entries as closing_reference', 'closing_reference.id', '=', 'steps.closing_reason_reference_id')
            ->where('steps.company_id', $scope->company->id)->where('steps.application_id', $record->id)
            ->latest('steps.id')->limit(100)
            ->get(['steps.id', 'steps.actor_id', 'steps.from_stage', 'steps.to_stage', 'steps.public_status', 'steps.created_at',
                'closing_reference.code as closing_reason_code', 'closing_reference.name as closing_reason_name', 'closing_reference.labels as closing_reason_labels']);

        $locale = app()->getLocale();
        $this->localizeReason($record, $locale);
        $history->each(fn (object $step) => $this->localizeReason($step, $locale));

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
        $visible = CandidateVisibility::query($scope->company)->whereKey($record->user_id)->select('users.id');
        $profile = CandidateVisibility::withApplicationContext($visible, $scope->company)->with('settings:user_id,data')->first();
        if ($profile === null) {
            return null;
        }

        $work = in_array('work_history', CandidateVisibility::fieldsFor($profile, $scope->company), true)
            ? $profile->careerEntries()->where('type', 'work')->orderBy('sort_order')->orderByDesc('id')->limit(10)->get(['id', 'data'])
                ->map(fn ($entry) => ['id' => $entry->id, ...Arr::only($entry->data, ['position', 'company', 'starts_at', 'ends_at', 'current'])])->all()
            : [];

        $skills = $profile->skills()->orderBy('skills.id')->limit(50)->get(['skills.id', 'skills.name']);

        return ['skills' => $skills->map->only(['id', 'name'])->all(), 'work_history' => $work];
    }

    private function localizeReason(object $record, string $locale): void
    {
        if ($record->closing_reason_code !== null) {
            $record->closing_reason_name = ReferenceCatalog::label((object) [
                'name' => $record->closing_reason_name,
                'labels' => $record->closing_reason_labels,
            ], $locale);
        }
    }

    public function board(RecruitmentScope $scope, array $filters): array
    {
        $query = ApplicationQuery::cards($scope)
            ->when(! empty($filters['job_id']), fn ($query) => $query->where('applications.job_id', $filters['job_id']));
        $stages = RecruitmentStage::forCompany($scope->company->id);
        $withdrawn = DB::raw('applications.withdrawn_at IS NOT NULL AS is_withdrawn');
        $stageCounts = (clone $query)->withoutEagerLoads()
            ->select(['cases.stage_key', 'applications.status', $withdrawn, DB::raw('COUNT(*) AS aggregate')])
            ->groupBy('cases.stage_key', 'applications.status', DB::raw('applications.withdrawn_at IS NOT NULL'))->get()
            ->groupBy(fn (Application $row) => RecruitmentStage::boardKey($row, $stages))
            ->map(fn ($rows) => $rows->sum('aggregate'));

        $stageCards = $query->latest('applications.created_at')->orderByDesc('applications.id')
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
}
