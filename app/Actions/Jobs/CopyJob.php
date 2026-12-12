<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Jobs\JobQuery;
use App\Services\Audit\AuditLogger;
use App\Services\Jobs\JobWrites;
use App\Rules\Jobs\JobFormRules;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CopyJob
{
    public function __construct(private AuditLogger $audit, private JobWrites $writes) {}

    public function handle(JobListing $job, User $actor): JobListing
    {
        $copy = DB::transaction(function () use ($job, $actor): JobListing {
            $current = $this->writes->lock($job, $actor, companyWide: true);
            $copy = $current->replicate([
                'published_at', 'closed_at', 'paused_at', 'archived_at', 'expires_at',
                'moderated_by', 'moderated_at', 'moderation_note', 'moderation_status', 'views_count',
            ]);
            $copy->fill([
                'status' => JobStatus::Closed,
                'is_draft' => true,
                'slug' => Str::slug($current->title).'-'.Str::lower(Str::random(6)),
            ])->save();
            $current->load(['skills:id', 'jobFormDetails:job_id,data']);
            $copy->skills()->sync($current->skills->modelKeys());
            $occupation = Arr::only($current->jobFormDetails->data ?? [], array_keys(JobFormRules::occupation(false)));
            if ($occupation !== []) {
                $copy->jobFormDetails()->create(['data' => ['category_id' => $copy->category_id, ...$occupation]]);
            }
            $this->audit->record('job.created', $copy, ['copied_from' => $current->id]);

            return $copy;
        }, attempts: 5);

        return $copy->load(JobQuery::employerRelations());
    }
}
