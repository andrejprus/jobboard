<?php

namespace App\Queries\Applications;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Services\Applications\ApplicationDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

final class AdminApplications
{
    public const int HISTORY_LIMIT = 25;

    /** @return array{LengthAwarePaginator<int, Application>,array<string,int>} */
    public function page(array $filters, int $pageSize, ?ApplicationStatus $status): array
    {
        $hasCases = Schema::hasTable((new RecruitmentCase)->getTable());
        $query = $this->records($hasCases);

        if ($company = ($filters['company'] ?? null)) {
            $query->whereHas('job', fn (Builder $q) => $q->where('company_id', $company));
        }

        $counts = ['all' => (clone $query)->count()];
        foreach ([...ApplicationStatus::PIPELINE, ApplicationStatus::Withdrawn] as $choice) {
            $subset = clone $query;
            $this->filterStatus($subset, $choice, $hasCases);
            $counts[$choice->value] = $subset->count();
        }
        if ($status !== null) {
            $this->filterStatus($query, $status, $hasCases);
        }

        $page = $query->latest((new Application)->qualifyColumn('created_at'))->latest((new Application)->qualifyColumn('id'))->paginate($pageSize, page: (int) ($filters['page'] ?? 1), total: $counts[$status->value ?? 'all'])
            ->through(fn (Application $application) => $application
                ->setAttribute('api_has_resume', ApplicationDocuments::isResumePath((string) $application->resume_path)));

        return [$page, $counts];
    }

    /** @param Builder<Application> $query */
    private function filterStatus(Builder $query, ApplicationStatus $status, bool $hasCases): void
    {
        $query->where(fn (Builder $selection) => $selection
            ->where(fn (Builder $effective) => $effective->whereNull('withdrawn_at')->whereRecruitmentStatuses([$status], $hasCases))
            ->when($status === ApplicationStatus::Withdrawn, fn (Builder $withdrawn) => $withdrawn->orWhereNotNull('withdrawn_at')));
    }

    public function details(int $id): Application
    {
        $hasCases = Schema::hasTable((new RecruitmentCase)->getTable());
        $record = $this->records($hasCases)->whereKey($id)->firstOrFail();
        $companyId = $record->job?->company_id;
        $history = $hasCases && $companyId !== null
            ? $record->stageTransitions()
                ->where('company_id', $companyId)->whereNotNull('public_status')
                ->latest('created_at')->latest('id')->limit(self::HISTORY_LIMIT)
                ->get(['id', 'public_status', 'created_at'])
            : collect();

        return $record->setAttribute('api_has_resume', ApplicationDocuments::isResumePath((string) $record->resume_path))
            ->setRelation('admin_status_history', $history);
    }

    /** @return Builder<Application> */
    private function records(bool $hasCases): Builder
    {
        $query = Application::query()->select([
            (new Application)->qualifyColumn('id'), (new Application)->qualifyColumn('job_id'), (new Application)->qualifyColumn('user_id'), (new Application)->qualifyColumn('status'),
            (new Application)->qualifyColumn('resume_path'), (new Application)->qualifyColumn('created_at'), (new Application)->qualifyColumn('updated_at'), (new Application)->qualifyColumn('withdrawn_at'),
        ])->with(['job:id,title,company_id', 'job.company:id,name']);

        if ($hasCases) {
            $query->withAggregate('recruitmentCase as public_status', 'public_status');
        }

        return $query;
    }
}
