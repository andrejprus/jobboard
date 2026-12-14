<?php

namespace App\Services\Jobs;

use App\Actions\Jobs\PersistJobForm;
use App\Enums\Jobs\JobDraftStatus;
use App\Enums\Jobs\JobFormIntent;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class CommitJobDraft
{
    public function __construct(private AuditLogger $audit, private PersistJobForm $forms) {}

    public function commit(Company $company, User $actor, int $id, int $revision, JobFormIntent $intent): array
    {
        $publish = $intent === JobFormIntent::Publish;

        return DB::transaction(function () use ($company, $actor, $id, $revision, $publish): array {
            $actor = $actor->fresh();
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            abort_unless($actor && CompanyAccess::hasAbility($actor, $company, CompanyAccess::JOBS_MANAGE), 403);
            $drafts = new JobDrafts($company, $actor);
            $draft = $drafts->find($id, lock: true);
            ApiProblem::when((int) $draft->revision !== $revision, 409, 'jobboard_messages.draft_edit_conflict');
            if (JobDraftStatus::from($draft->status) === JobDraftStatus::Published) {
                return JobDrafts::record($draft);
            }

            $job = $draft->job_id === null ? null : $drafts->editableJob($draft->job_id, lock: true);
            if ($job === null) {
                Gate::forUser($actor)->authorize('create', [JobListing::class, $company]);
                ApiProblem::unless($publish, 422, 'jobboard_validation.job_publish_new');
            } else {
                ApiProblem::unless(hash_equals($draft->source_fingerprint, JobDrafts::fingerprint($job)), 409, 'jobboard_messages.draft_job_conflict');
            }

            if ($publish || $job?->isAvailable()) {
                JobPublication::assertAllowed($company);
            }

            $new = $job === null;
            [$job, $data, $changed] = $this->forms->handle($company, $actor, $job, JobDrafts::data($draft), $publish, $draft->copied_from_id);

            $this->audit->record($new ? 'job.created' : 'job.updated', $job, [
                'draft_id' => $draft->id,
                'copied_from' => $draft->copied_from_id,
                'fields' => $changed,
                'published' => $publish,
            ]);

            $committed = $drafts->query()->where(['id' => $id, 'status' => JobDraftStatus::Draft, 'revision' => $revision])->update([
                'status' => JobDraftStatus::Published->value,
                'published_job_id' => $job->id,
                'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            ApiProblem::unless($committed === 1, 409, 'jobboard_messages.draft_publish_conflict');
            RecruitmentActivity::record($company->id, $actor->id, $publish ? 'job.publish' : 'job.updated', 'job', $job->id);

            return JobDrafts::record($drafts->find($id));
        }, attempts: 5);
    }
}
