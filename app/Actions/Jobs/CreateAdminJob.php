<?php

namespace App\Actions\Jobs;

use App\Actions\Companies\AuthorizeBusinessWrite;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Jobs\JobStatus;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final readonly class CreateAdminJob
{
    public function __construct(private AuthorizeBusinessWrite $writes, private PersistJobForm $forms) {}

    public function handle(User $actor, array $input): JobListing
    {
        return $this->writes->create($actor, 'admin.jobs', JobListing::class, $input, function () use ($actor, $input): JobListing {
            $company = Company::query()->lockForUpdate()->findOrFail($input['company_id']);
            $owner = $company->user()->lockForUpdate()->firstOrFail();
            ApiProblem::unless($owner->isEmployer() && ! $owner->isBlocked()
                && in_array($company->company_status, [CompanyStatus::Active, CompanyStatus::Draft], true), 409, 'api_errors.conflict');

            if (isset($input['form'])) {
                return $this->forms->handle($company, $actor, null, $input['form'], legacyFields: Arr::only($input, 'salary_range'))[0];
            }

            return $company->jobs()->create([
                ...Arr::only($input, ['title', 'description', 'location', 'category_id', 'job_type_id', 'salary_range']),
                'slug' => Str::limit(Str::slug($input['title']), 220, '').'-'.Str::lower(Str::random(10)),
                'is_draft' => true,
                'status' => JobStatus::Closed,
                'published_at' => null,
            ]);
        });
    }
}
