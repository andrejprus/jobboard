<?php

namespace App\Services\CompanyTeams;

use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Users\User;

final readonly class CompanyContext
{
    public function selected(User $actor, ?int $companyId = null): ?Company
    {
        $company = CompanyAccess::resolve($actor, $companyId);
        ApiProblem::when($companyId !== null && $company === null, 403, 'jobboard_messages.company_access_forbidden');

        return $company;
    }

    public function require(User $actor, ?int $companyId = null, ?string $ability = null): Company
    {
        $company = $this->selected($actor, $companyId);
        ApiProblem::when($company === null, 403, 'jobboard_messages.company_selection_required');
        abort_if($ability !== null && ! CompanyAccess::hasAbility($actor, $company, $ability), 403);

        return $company;
    }
}
