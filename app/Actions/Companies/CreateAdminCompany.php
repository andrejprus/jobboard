<?php

namespace App\Actions\Companies;

use App\Data\Companies\CompanyData;
use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Validation\ValidationException;

final readonly class CreateAdminCompany
{
    public function __construct(private AuthorizeBusinessWrite $writes, private CreateCompany $create, private SaveCompanyManagement $management) {}

    public function handle(User $actor, array $input): Company
    {
        return $this->writes->create($actor, 'admin.companies', Company::class, $input, function () use ($input): Company {
            $owner = User::query()->lockForUpdate()->findOrFail($input['owner_id']);
            if (! $owner->isEmployer() || $owner->isBlocked()) {
                throw ValidationException::withMessages(['owner_id' => __('validation.exists', ['attribute' => __('enums.cabinet.employer.label')])]);
            }
            $company = ($this->create)($owner, CompanyData::fromValidated($input));
            $this->management->saveCollections($company, $input);
            $company->forceFill(['company_status' => CompanyStatus::Draft])->save();

            return $company;
        });
    }
}
