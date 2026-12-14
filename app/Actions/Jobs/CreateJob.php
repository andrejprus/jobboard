<?php

namespace App\Actions\Jobs;

use App\Actions\Companies\CreateCompany;
use App\Actions\Companies\UpdateCompany;
use App\Data\Companies\CompanyData;
use App\Data\Jobs\JobCreationData;
use App\Enums\Jobs\JobStatus;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Jobs\JobQuery;
use App\Services\Audit\AuditLogger;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Jobs\JobPublication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CreateJob
{
    public function __construct(
        private AuditLogger $audit,
        private WriteJobOccupation $occupation,
        private CreateCompany $createCompany,
        private UpdateCompany $updateCompany,
    ) {}

    public function handle(User $actor, ?Company $company, JobCreationData $data): JobListing
    {
        $job = DB::transaction(function () use ($actor, $company, $data): JobListing {
            $author = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($author->isEmployer() && ! $author->isBlocked(), 403);
            $name = $data->companyName;
            $currentCompany = $company === null
                ? CompanyAccess::resolve($author)
                : Company::query()->lockForUpdate()->findOrFail($company->id);
            if ($currentCompany === null) {
                $currentCompany = ($this->createCompany)($author, new CompanyData($name, [
                    'description' => __('jobboard_messages.default_company_profile'),
                ]));
            } else {
                if ($company === null && $author->ownedCompanies()->whereKeyNot($currentCompany->id)->exists()) {
                    throw ValidationException::withMessages([
                        'company_id' => __('validation.required', ['attribute' => __('validation.attributes.company_id')]),
                    ]);
                }
                abort_unless(CompanyAccess::allows($author, $currentCompany, CompanyAccess::JOBS_MANAGE), 403);
                if ($currentCompany->name !== $name && CompanyAccess::allows($author, $currentCompany, CompanyAccess::COMPANY_MANAGE)) {
                    $currentCompany = ($this->updateCompany)($currentCompany, ['name' => $name]);
                }
            }

            $closed = ($author->settings?->data['default_job_visibility'] ?? null) === JobStatus::Closed->value;
            if (! $closed) {
                JobPublication::assertAllowed($currentCompany);
            }
            $job = $currentCompany->jobs()->create([
                ...$data->fields, 'slug' => Str::slug($data->fields['title']).'-'.Str::lower(Str::random(6)),
                'status' => $closed ? JobStatus::Closed : JobStatus::Active,
                'is_draft' => $closed, 'published_at' => $closed ? null : now(),
            ]);
            $this->occupation->run($job, $data->occupation, $data->skills);
            $this->audit->record('job.created', $job, ['company_id' => $currentCompany->id, 'status' => $job->status?->value]);

            return $job;
        }, attempts: 5);

        return $job->load(JobQuery::employerRelations());
    }
}
