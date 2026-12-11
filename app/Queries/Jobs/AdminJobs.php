<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobAdminSort;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Moderation\ModerationStatus;
use App\Enums\System\SortDirection;
use App\Filters\BooleanSearch;
use App\Models\Jobs\JobListing;
use App\Queries\Audit\AdminHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class AdminJobs
{
    /** @return LengthAwarePaginator<int, JobListing> */
    public function page(array $filters, int $pageSize): LengthAwarePaginator
    {
        $query = $this->query();
        if ($search = ($filters['search'] ?? null)) {
            BooleanSearch::whereContains($query, 'title', $search);
        }
        foreach (['company' => 'company_id', 'category' => 'category_id', 'country' => 'country', 'city' => 'city'] as $filter => $column) {
            if ($value = ($filters[$filter] ?? null)) {
                $query->where($column, $value);
            }
        }

        if (isset($filters['moderation_status'])) {
            $query->where('moderation_status', ModerationStatus::from($filters['moderation_status']));
        }
        if (isset($filters['status'])) {
            $query->lifecycle(JobLifecycle::from($filters['status']), requireApproval: false);
        }
        $sort = isset($filters['sort']) ? JobAdminSort::from($filters['sort']) : JobAdminSort::CreatedAt;
        $direction = isset($filters['direction']) ? SortDirection::from($filters['direction']) : SortDirection::Desc;

        return $query->orderBy($sort->value, $direction->value)
            ->latest('id')->paginate($pageSize, page: (int) ($filters['page'] ?? 1));
    }

    public function details(JobListing $job): JobListing
    {
        $record = $this->query()->with('jobFormDetails')->whereKey($job->id)->firstOrFail();
        $record->setAttribute('adminHistory', AdminHistory::for($record, ['job']));

        return $record;
    }

    /** @return Builder<JobListing> */
    private function query(): Builder
    {
        return JobListing::query()->with(['company:id,name', 'category:id,name', 'jobType:id,name'])
            ->withCount(['applications', 'reports']);
    }
}
