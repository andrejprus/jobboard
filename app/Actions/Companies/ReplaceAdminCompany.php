<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final readonly class ReplaceAdminCompany
{
    public function __construct(private AuthorizeBusinessWrite $writes, private UpdateCompany $update, private AuditLogger $audit) {}

    public function handle(User $actor, Company $company, array $input): void
    {
        DB::transaction(function () use ($actor, $company, $input): void {
            $this->writes->handle($actor, 'admin.companies');
            $current = Company::query()->where('user_id', $company->user_id)->lockForUpdate()->findOrFail($company->id);
            ApiProblem::when($current->company_status === CompanyStatus::Archived, 409, 'api_errors.conflict');
            $fields = ['name' => $input['name'], 'website' => $input['website'] ?? null];
            $changed = $current->fill($fields)->getDirty();
            if ($changed === []) {
                return;
            }

            $updated = ($this->update)($current, $fields);
            $updated->increment('profile_revision');
            $this->audit->record('company.updated', $updated, ['fields' => array_keys($changed)]);
        }, attempts: 3);
    }
}
