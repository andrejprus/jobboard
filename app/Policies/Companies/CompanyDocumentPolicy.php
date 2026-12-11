<?php

namespace App\Policies\Companies;

use App\Enums\Companies\CompanyDocumentVisibility;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;

final class CompanyDocumentPolicy
{
    public function manage(User $user, Company $company): bool
    {
        return CompanyAccess::allows($user, $company, CompanyAccess::COMPANY_MANAGE);
    }

    public function view(User $user, CompanyDocument $document, Company $company): bool
    {
        if ($document->company_id !== $company->id) {
            return false;
        }
        if ($document->type->isLegalEvidence() && ! $this->manage($user, $company)) {
            return false;
        }

        return match ($document->visibility) {
            CompanyDocumentVisibility::Public, CompanyDocumentVisibility::Members => CompanyAccess::isOwner($user, $company) || CompanyAccess::membership($user, $company) !== null,
            CompanyDocumentVisibility::Recruiters => CompanyAccess::allows($user, $company, CompanyAccess::APPLICATIONS_MANAGE),
            CompanyDocumentVisibility::Administrators => $this->manage($user, $company),
            CompanyDocumentVisibility::Private => CompanyAccess::isOwner($user, $company) || $document->uploaded_by === $user->id,
        };
    }
}
