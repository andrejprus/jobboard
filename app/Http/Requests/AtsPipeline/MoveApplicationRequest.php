<?php

namespace App\Http\Requests\AtsPipeline;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\JobOffers\ValidApplicationStatusTransition;
use SanderMuller\FluentValidation\FluentRule;

final class MoveApplicationRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'stage_key' => FluentRule::string()->bail()->required()->max(40)->rule(new ValidApplicationStatusTransition),
            'closing_reason' => FluentRule::string()->nullable()->max(2000),
        ];
    }
}
