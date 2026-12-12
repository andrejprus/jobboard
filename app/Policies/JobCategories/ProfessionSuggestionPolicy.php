<?php

namespace App\Policies\JobCategories;

use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;

final class ProfessionSuggestionPolicy
{
    public function create(User $user, Company $company): bool
    {
        return CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE)
            && ! in_array($company->company_status, [CompanyStatus::Suspended, CompanyStatus::Archived], true);
    }

    public function viewAny(User $user): bool
    {
        return $user->can('admin.references');
    }

    public function update(User $user, ProfessionSuggestion $suggestion): bool
    {
        return $this->viewAny($user) && $suggestion->author_id !== $user->id;
    }
}
