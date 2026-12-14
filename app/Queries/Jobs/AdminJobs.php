<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobAdminSort;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Moderation\ModerationStatus;
use App\Enums\System\SortDirection;
use App\Filters\Jobs\AdminReferenceFilter;
use App\Filters\Jobs\JobKeywords;
use App\Models\Jobs\JobListing;
use App\Queries\Audit\AdminHistory;
use App\Services\Jobs\JobDrafts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class AdminJobs
{
    /** @return array{LengthAwarePaginator<int, JobListing>, array<string, int>} */
    public function pageWithCounts(array $filters, int $pageSize): array
    {
        $query = $this->query();
        if (isset($filters['reference_id'])) {
            AdminReferenceFilter::apply($query, (int) $filters['reference_id']);
        }

        if ($search = ($filters['search'] ?? null)) {
            JobKeywords::apply($query, $search);
        }
        foreach (['company' => 'company_id', 'category' => 'category_id', 'country' => 'country', 'city' => 'city'] as $filter => $column) {
            if ($value = ($filters[$filter] ?? null)) {
                $query->where($column, $value);
            }
        }

        if (isset($filters['moderation_status'])) {
            $query->where('moderation_status', ModerationStatus::from($filters['moderation_status']));
        }
        $selected = isset($filters['status']) ? JobLifecycle::from($filters['status']) : null;
        $base = clone $query;
        if ($selected) {
            $query->lifecycle($selected, requireApproval: false);
        }
        $sort = isset($filters['sort']) ? JobAdminSort::from($filters['sort']) : JobAdminSort::CreatedAt;
        $direction = isset($filters['direction']) ? SortDirection::from($filters['direction']) : SortDirection::Desc;

        $page = $query->orderBy($sort->value, $direction->value)
            ->latest('id')->paginate($pageSize, page: (int) ($filters['page'] ?? 1));
        $counts = [];
        foreach (JobLifecycle::cases() as $status) {
            $counts[$status->value] = $status === $selected
                ? $page->total() : (clone $base)->lifecycle($status, requireApproval: false)->count();
        }

        return [$page, ['all' => $selected ? array_sum($counts) : $page->total(), ...$counts]];
    }

    public function details(JobListing $job, bool $editing): JobListing
    {
        $record = $this->query()->with(['jobFormDetails' => static fn ($form) => $form->withOccupation()])->whereKey($job->id)->firstOrFail();
        $record->setAttribute('adminHistory', AdminHistory::for($record, ['job']));
        if ($editing) {
            $record->setAttribute('editorForm', JobDrafts::editableFields($record));
            $record->load('skills:id,name');
        }

        return $record;
    }

    /** @return Builder<JobListing> */
    private function query(): Builder
    {
        return JobListing::query()->with(['company:id,name', 'category:id,name', 'category.referenceEntry:id,kind,native_id,labels,active', 'jobType:id,name', 'jobFormDetails' => static fn ($form) => $form->select(['job_id', 'subcategory_id', 'profession_id'])->withOccupation()])
            ->withCount(['applications', 'reports']);
    }
}
