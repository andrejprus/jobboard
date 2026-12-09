<?php

namespace App\Queries\AtsPipeline;

use App\Filters\BooleanSearch;
use App\Models\Applications\Application;
use App\Queries\Applications\ApplicationQuery;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class PipelineQuery
{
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
        $record = ApplicationQuery::cards($scope)->findOrFail($application);
        $notes = $scope->can(CompanyAccess::NOTES_VIEW)
            ? DB::table('recruitment_notes')->where('application_id', $record->id)->latest('id')
                ->limit(100)->get(['id', 'author_id', 'body', 'created_at'])
            : [];
        $history = DB::table('recruitment_stage_transitions')->where('company_id', $scope->company->id)
            ->where('application_id', $record->id)->latest('id')->limit(100)
            ->get(['id', 'actor_id', 'from_stage', 'to_stage', 'public_status', 'created_at']);

        return ['application' => $record, 'notes' => $notes, 'history' => $history];
    }

    public function board(RecruitmentScope $scope, array $filters): array
    {
        $query = ApplicationQuery::cards($scope)->whereNull('applications.withdrawn_at')
            ->when(! empty($filters['job_id']), fn ($query) => $query->where('applications.job_id', $filters['job_id']));
        $stages = RecruitmentStage::forCompany($scope->company->id);
        $stageCounts = (clone $query)->withoutEagerLoads()
            ->select(['cases.stage_key', 'applications.status', DB::raw('COUNT(*) AS aggregate')])
            ->groupBy('cases.stage_key', 'applications.status')->get()
            ->groupBy(fn (Application $row) => RecruitmentStage::currentKey($row, $stages))
            ->map(fn ($rows) => $rows->sum('aggregate'));

        $stageCards = $query->latest('applications.created_at')->orderByDesc('applications.id')
            ->paginate(60, page: (int) ($filters['page'] ?? 1));

        $cards = $stageCards->getCollection()
            ->groupBy(fn (Application $application) => RecruitmentStage::currentKey($application, $stages));

        return ['stages' => $stages, 'counts' => $stageCounts, 'cards' => $cards, 'page' => $stageCards];
    }
}
