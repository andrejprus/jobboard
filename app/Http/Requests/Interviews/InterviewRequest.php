<?php

namespace App\Http\Requests\Interviews;

use App\Data\Interviews\InterviewSchedule;
use App\Enums\Interviews\InterviewFormat;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Rules\Interviews\ValidInterviewPeriod;
use App\Rules\SafeUrl;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

abstract class InterviewRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::INTERVIEWS_MANAGE;

    public function messages(): array
    {
        return ['starts_at.after' => __('recruitment_validation.interview.future_start')];
    }

    public function rules(): array
    {
        $location = Fields::text(500)->nullable();

        return [
            'starts_at' => FluentRule::date()->requiredUnless('status', 'cancelled', 'completed')->after('now'),
            'ends_at' => FluentRule::date()->bail()->requiredUnless('status', 'cancelled', 'completed')->rule(new ValidInterviewPeriod),
            'timezone' => FluentRule::field()->sometimes()->nullable()->rule('timezone'),
            'format' => FluentRule::field()->requiredUnless('status', 'cancelled', 'completed')->in(array_column(InterviewFormat::cases(), 'value')),
            'location' => $this->input('format') === 'remote' ? $location->rule('url:https')->rule(new SafeUrl) : $location,
            'contact' => Fields::text(255)->nullable(),
            'instructions' => Fields::text(InterviewSchedule::INSTRUCTIONS_LIMIT)->nullable(),
            'instructions_document' => FluentRule::array(['type', 'content'])->nullable(),
            'organizer_id' => Fields::id()->nullable(),
        ];
    }
}
