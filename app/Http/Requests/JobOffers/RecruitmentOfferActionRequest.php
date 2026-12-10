<?php

namespace App\Http\Requests\JobOffers;

use App\Enums\JobOffers\OfferAction;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentOfferActionRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'action' => FluentRule::string()->required()->enum(OfferAction::class),
            'revision' => FluentRule::integer()->required()->min(1),
        ];
    }
}
