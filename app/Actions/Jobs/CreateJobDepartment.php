<?php

namespace App\Actions\Jobs;

use App\Models\Companies\Company;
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
                $id = DB::table('job_form_departments')->insertGetId([
                    'company_id' => $company->id, 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $attributes = __('validation.attributes');
                throw ValidationException::withMessages(['name' => __('validation.unique', ['attribute' => $attributes['name'] ?? 'name'])]);
            }
            $this->audit->record('job.department_created', $company, ['department_id' => $id]);

            return ['id' => $id, 'name' => $name];
        }, attempts: 5);
    }
}
