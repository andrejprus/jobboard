<?php

namespace App\Http\Requests\Employer;

use SanderMuller\FluentValidation\FluentRule;

final class MoveApplicationRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'stage_key' => FluentRule::string()->required()->max(40),
            'closing_reason' => FluentRule::string()->nullable()->max(2000),
        ];
    }
}
