<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Resources\Admin\JobAdminResource;
use App\Models\JobListing;
use App\Models\Report;
use App\Support\Admin\AdminHistory;
use App\Support\Audit\AuditLogger;
use App\Support\BooleanSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

final class JobController
{
    public function index(AdminFilters $request): AnonymousResourceCollection
    {
        $query = $this->query();
        if ($search = $request->validated('search')) {
            BooleanSearch::whereContains($query, 'job_listings.title', $search);
        }
        foreach (['company' => 'company_id', 'category' => 'category_id', 'country' => 'country', 'city' => 'city', 'moderation_status' => 'moderation_status'] as $filter => $column) {
            if ($value = $request->validated($filter)) {
                $query->where($column, $value);
            }
        }

        match ($request->validated('status')) {
            'active' => $query->active()->whereNull('archived_at')->where('is_draft', false)->whereNull('paused_at')->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
            'closed' => $query->where('status', 'closed')->whereNull('archived_at')->where('is_draft', false)->whereNull('paused_at'),
            'expired' => $query->active()->whereNull('archived_at')->where('is_draft', false)->whereNull('paused_at')->where('expires_at', '<=', now()),
            'archived' => $query->whereNotNull('archived_at'),
            'draft' => $query->whereNull('archived_at')->where('is_draft', true),
            'paused' => $query->whereNull('archived_at')->where('is_draft', false)->whereNotNull('paused_at'),
            default => null,
        };

        $column = match ($request->validated('sort')) {
            'id' => 'job_listings.id',
            'title' => 'job_listings.title',
            'status' => 'job_listings.status',
            default => 'job_listings.created_at',
        };

        return JobAdminResource::collection($query->orderBy($column, $request->validated('direction', 'desc'))
            ->latest('job_listings.id')->paginate($request->pageSize())->withQueryString());
    }

    public function show(Request $request, JobListing $job): JsonResponse
    {
        $job = $this->query()->whereKey($job->id)->firstOrFail();

        return response()->json(['data' => [
            ...(new JobAdminResource($job))->resolve($request),
            'description' => $job->description,
            'history' => AdminHistory::for($job, ['job']),
        ]]);
    }

    public function update(Request $request, JobListing $job, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|in:approve,reject,request_corrections,hide,archive',
            'note' => 'required_if:action,reject,request_corrections,hide,archive|nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $data, $job, $audit) {
            $job->refresh();
            $action = $data['action'];
            $next = match ($action) {
                'approve' => ['moderation_status' => 'approved'],
                'reject' => ['moderation_status' => 'rejected'],
                'request_corrections' => ['moderation_status' => 'corrections_requested'],
                'hide' => ['moderation_status' => 'hidden'],
                'archive' => ['status' => 'closed', 'archived_at' => now(), 'closed_at' => $job->closed_at ?? now()],
            };
            $before = $job->only(array_keys($next));
            $job->forceFill([
                ...$next, 'moderated_at' => now(), 'moderated_by' => $request->user()->id,
                'moderation_note' => $data['note'] ?? null,
            ])->save();

            $audit->record("job.{$action}", $job, [
                'before' => $before, 'after' => $job->only(array_keys($next)), 'reason' => $data['note'] ?? null,
            ]);
        }, 3);

        return $this->show($request, $job);
    }

    private function query(): Builder
    {
        return JobListing::query()->with(['company:id,name', 'category:id,name', 'jobType:id,name'])
            ->withCount('applications')->addSelect([
                'reports_count' => Report::query()->where('reportable_type', JobListing::class)
                    ->whereColumn('reportable_id', 'job_listings.id')->selectRaw('count(*)'),
            ]);
    }
}
