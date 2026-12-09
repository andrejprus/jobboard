<?php

namespace App\Http\Requests\Employer;

use SanderMuller\FluentValidation\FluentRule;

final class RecruitmentOfferActionRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'action' => FluentRule::string()->required()->in(['submit', 'approve', 'return', 'send', 'withdraw']),
            'revision' => FluentRule::integer()->required()->min(1),
        ];
    }
}
