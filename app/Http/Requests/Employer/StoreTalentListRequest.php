<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class StoreTalentListRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TALENT_MANAGE;

    public function rules(): array
    {
        return [
            'name' => FluentRule::string()->required()->max(150),
            'category' => FluentRule::string()->nullable()->max(150),
        ];
    }
}
