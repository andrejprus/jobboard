<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class SetCompanyStatus
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(User $actor, Company $company, CompanyStatus $status, string $reason): void
    {
        Gate::forUser($actor)->authorize('admin.companies');

        DB::transaction(function () use ($company, $status, $reason): void {
            $locked = Company::query()->lockForUpdate()->findOrFail($company->id);
            if ($locked->company_status === $status) {
                return;
            }

            $previous = $locked->company_status;
            $locked->forceFill(['company_status' => $status])->save();
            $this->audit->record('company.lifecycle_changed', $locked, [
                'before' => $previous->value, 'after' => $status->value, 'reason' => $reason,
            ]);
        }, 3);
    }
}
