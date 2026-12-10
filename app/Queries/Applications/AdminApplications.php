<?php

namespace App\Queries\Applications;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use App\Services\Applications\ApplicationDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

final class AdminApplications
{
    /** @return LengthAwarePaginator<int, Application> */
    public function page(array $filters, int $pageSize, ?ApplicationStatus $status): LengthAwarePaginator
    {
        $query = Application::query()->select('applications.*')->with(['job:id,title,company_id', 'job.company:id,name']);

        $hasCases = Schema::hasTable('recruitment_cases');
        if ($hasCases) {
            $query->leftJoin('recruitment_cases', 'recruitment_cases.application_id', '=', 'applications.id')
                ->addSelect('recruitment_cases.public_status');
        }

        if ($company = ($filters['company'] ?? null)) {
            $query->whereHas('job', fn (Builder $q) => $q->where('company_id', $company));
        }

        if ($status !== null) {
            $query->whereRaw($hasCases
                ? 'COALESCE(recruitment_cases.public_status, applications.status) = ?'
                : 'applications.status = ?', [$status]);
        }

        return $query->latest('applications.created_at')->latest('applications.id')->paginate($pageSize, page: (int) ($filters['page'] ?? 1))
            ->through(fn (Application $application) => $application
                ->setAttribute('api_has_resume', ApplicationDocuments::isResumePath((string) $application->resume_path)));
    }
}
