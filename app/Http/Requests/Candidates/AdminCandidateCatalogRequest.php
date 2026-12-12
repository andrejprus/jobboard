<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Administration\FiltersByReference;
use App\Enums\Candidates\CandidateAdminStatus;
use App\Http\Requests\Users\AdminUserCatalogRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\StringRule;

final class AdminCandidateCatalogRequest extends AdminUserCatalogRequest
{
    use FiltersByReference;

    public function rules(): array
    {
        return [...parent::rules(), ...$this->referenceFilter()];
    }

    protected function statusRule(): StringRule
    {
        return FluentRule::string()->nullable()->enum(CandidateAdminStatus::class);
    }
}
