<?php

namespace App\Actions\Jobs;

use App\Actions\Companies\AuthorizeBusinessWrite;
use App\Exceptions\ApiProblem;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Jobs\JobDrafts;
use App\Services\Jobs\JobPublication;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class ReplaceAdminJob
{
    public function __construct(
        private AuthorizeBusinessWrite $writes,
        private AuditLogger $audit,
        private WriteJobOccupation $occupation,
        private PersistJobForm $forms,
    ) {}

    public function handle(User $actor, JobListing $job, array $input): void
    {
        DB::transaction(function () use ($actor, $job, $input): void {
            $this->writes->handle($actor, 'admin.jobs');
            $company = $job->company()->lockForUpdate()->firstOrFail();
            $current = JobListing::query()->where('company_id', $job->company_id)->lockForUpdate()->findOrFail($job->id);
            ApiProblem::when($current->archived_at !== null, 409, 'jobboard_validation.job_archive_copy');
            if (isset($input['form'])) {
                if ($current->isAvailable()) {
                    JobPublication::assertAllowed($company);
                }
                $form = JobDrafts::editableFields($current);
                foreach ($input['form'] as $name => $value) {
                    // Field groups may be partial. Lists and rich text are replaced as a unit.
                    $form[$name] = in_array($name, ['salary', 'conditions', 'application', 'location', 'contact'], true) && is_array($value)
                        ? array_replace($form[$name] ?? [], $value) : $value;
                }
                [, , $changes] = $this->forms->handle($company, $actor, $current, $form, legacyFields: Arr::only($input, 'salary_range'));
                if ($changes !== []) {
                    $this->audit->record('job.updated', $current, ['fields' => $changes]);
                }

                return;
            }
            $current->fill(Arr::only($input, ['title', 'description', 'location', 'category_id', 'job_type_id', 'salary_range']));
            $changed = $current->getDirty();
            if ($changed === []) {
                return;
            }

            $this->occupation->run($current, [], null, $current->isDirty('category_id'));
            $details = $current->jobFormDetails()->lockForUpdate()->first();
            $data = $details->data ?? [];
            // Geographic references and salary intervals must stay consistent with their projection.
            ApiProblem::when($current->isDirty('location') && (! empty($data['location']) || $current->city || $current->country || $current->company_office_id)
                || $current->isDirty('salary_range') && ! empty($data['salary']), 409, 'api_errors.conflict');
            if ($details) {
                if ($current->isDirty('description')) {
                    $data['description'] = RichTextDocument::fromPlainText($current->description);
                }
                $details->update(['data' => [...$data, ...Arr::only($changed, ['title', 'job_type_id'])]]);
            }
            $current->save();
            $this->audit->record('job.updated', $current, ['fields' => array_keys($changed)]);
        }, attempts: 3);
    }
}
