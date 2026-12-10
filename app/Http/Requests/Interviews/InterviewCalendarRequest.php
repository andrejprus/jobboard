<?php

namespace App\Http\Requests\Interviews;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class InterviewCalendarRequest extends CompanyRecruitmentRequest
{
    public function rules(): array
    {
        return [
            'month' => FluentRule::date()->format('Y-m')->required(),
            'view_timezone' => Fields::text(80)->nullable()->rule('timezone:all_with_bc'),
            'participant_id' => Fields::id()->nullable(),
            'application_id' => Fields::id()->nullable(),
        ];
    }
}
