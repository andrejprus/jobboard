<?php

namespace App\Http\Requests\CompanyTeams;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Rules\ValidPhoneNumber;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateOwnTeamProfileRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'work_email' => Fields::email()->nullable(),
            'work_phone' => Fields::text(100)->nullable()->rule(new ValidPhoneNumber(null)),
            'professional_description' => Fields::text(3000)->nullable(),
            'is_public_contact' => FluentRule::boolean()->required(),
            'id' => FluentRule::field()->prohibited(),
            'member_id' => FluentRule::field()->prohibited(),
            'user_id' => FluentRule::field()->prohibited(),
            'role' => FluentRule::field()->prohibited(),
        ];
    }
}
