<?php

namespace App\Http\Requests\JobOffers;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Models\JobOffers\RecruitmentOffer;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

abstract class SaveRecruitmentOfferRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::OFFERS_MANAGE;

    public function rules(): array
    {
        return [
            'title' => FluentRule::string()->required()->max(150),
            'terms' => FluentRule::string()->requiredWithout('terms_document')->nullable()->max(RecruitmentOffer::TERMS_LIMIT),
            'terms_document' => FluentRule::array(['type', 'content'])->nullable(),
            'expires_on' => FluentRule::date()->required()->format('Y-m-d')->afterOrEqual('today'),
        ];
    }
}
