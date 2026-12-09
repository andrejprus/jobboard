<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

final class SaveRecruitmentOfferRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::OFFERS_MANAGE;

    public function rules(): array
    {
        $rules = [
            'title' => FluentRule::string()->required()->max(150),
            'terms' => FluentRule::string()->required()->max(20000),
            'expires_on' => FluentRule::date()->required()->format('Y-m-d')->afterOrEqual('today'),
        ];

        if ($this->isMethod('PATCH')) {
            $rules['revision'] = FluentRule::integer()->required()->min(1);
        }

        return $rules;
    }
}
