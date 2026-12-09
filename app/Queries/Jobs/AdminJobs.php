<?php

namespace App\Queries\Jobs;

use App\Filters\BooleanSearch;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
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
            BooleanSearch::whereContains($query, 'job_listings.title', $search);
        }
        foreach (['company' => 'company_id', 'category' => 'category_id', 'country' => 'country', 'city' => 'city', 'moderation_status' => 'moderation_status'] as $filter => $column) {
            if ($value = ($filters[$filter] ?? null)) {
                $query->where($column, $value);
            }
        }

        match (($filters['status'] ?? null)) {
            'active' => $query->active()->whereNull('archived_at')->where('is_draft', false)->whereNull('paused_at')->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
            'closed' => $query->where('status', 'closed')->whereNull('archived_at')->where('is_draft', false)->whereNull('paused_at'),
            'expired' => $query->active()->whereNull('archived_at')->where('is_draft', false)->whereNull('paused_at')->where('expires_at', '<=', now()),
            'archived' => $query->whereNotNull('archived_at'),
            'draft' => $query->whereNull('archived_at')->where('is_draft', true),
            'paused' => $query->whereNull('archived_at')->where('is_draft', false)->whereNotNull('paused_at'),
            default => null,
        };

        $column = match (($filters['sort'] ?? null)) {
            'id' => 'job_listings.id',
            'title' => 'job_listings.title',
            'status' => 'job_listings.status',
            default => 'job_listings.created_at',
        };

        return $query->orderBy($column, $filters['direction'] ?? 'desc')
            ->latest('job_listings.id')->paginate($pageSize, page: (int) ($filters['page'] ?? 1));
    }

    public function details(JobListing $job): JobListing
    {
        $record = $this->query()->with('jobFormDetails')->whereKey($job->id)->firstOrFail();
        $record->setAttribute('adminHistory', AdminHistory::for($record, ['job']));

        return $record;
    }

    private function query(): Builder
    {
        return JobListing::query()->with(['company:id,name', 'category:id,name', 'jobType:id,name'])
            ->withCount('applications')->addSelect([
                'reports_count' => Report::query()->where('reportable_type', (new JobListing)->getMorphClass())
                    ->whereColumn('reportable_id', 'job_listings.id')->selectRaw('count(*)'),
            ]);
    }
}
