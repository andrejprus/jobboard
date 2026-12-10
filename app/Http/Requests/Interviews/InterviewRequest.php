<?php

namespace App\Http\Requests\Interviews;

use App\Data\Interviews\InterviewSchedule;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewStatus;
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
            'starts_at' => FluentRule::date()->requiredUnless('status', InterviewStatus::Cancelled->value, InterviewStatus::Completed->value)->after('now'),
            'ends_at' => FluentRule::date()->bail()->requiredUnless('status', InterviewStatus::Cancelled->value, InterviewStatus::Completed->value)->rule(new ValidInterviewPeriod),
            'timezone' => FluentRule::field()->sometimes()->nullable()->rule('timezone'),
            'format' => FluentRule::enum(InterviewFormat::class)->requiredUnless('status', InterviewStatus::Cancelled->value, InterviewStatus::Completed->value),
            'location' => $this->input('format') === InterviewFormat::Remote->value ? $location->rule('url:https')->rule(new SafeUrl) : $location,
            'contact' => Fields::text(255)->nullable(),
            'instructions' => Fields::text(InterviewSchedule::INSTRUCTIONS_LIMIT)->nullable(),
            'instructions_document' => FluentRule::array(['type', 'content'])->nullable(),
            'organizer_id' => Fields::id()->nullable(),
        ];
    }
}
