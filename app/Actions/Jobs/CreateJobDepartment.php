<?php

namespace App\Actions\Jobs;

use App\Models\Companies\Company;
use App\Models\Jobs\JobFormDepartment;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class CreateJobDepartment
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Company $company, string $name): array
    {
        return DB::transaction(function () use ($company, $name): array {
            try {
                $department = JobFormDepartment::query()->create(['company_id' => $company->id, 'name' => $name]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['name' => __('validation.unique', ['attribute' => __('validation.attributes.name')])]);
            }
            $this->audit->record('job.department_created', $company, ['department_id' => $department->id]);

            return ['id' => $department->id, 'name' => $name];
        }, attempts: 5);
    }
}
