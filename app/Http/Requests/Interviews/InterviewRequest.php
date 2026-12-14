<?php

namespace App\Http\Requests\Interviews;

use App\Data\Interviews\InterviewSchedule;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\Interviews\InterviewType;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Rules\Interviews\ValidInterviewPeriod;
use App\Rules\SafeUrl;
use App\Services\CompanyTeams\CompanyAccess;
use SanderMuller\FluentValidation\FluentRule;

abstract class InterviewRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::INTERVIEWS_MANAGE;

    protected function prepareForValidation(): void
    {
        $type = $this->input('interview_type');
        if (is_string($type) && ($value = InterviewType::tryFrom($type)) !== null) {
            $this->merge(['format' => $value->format()->value]);
        }
    }

    public function messages(): array
    {
        return ['starts_at.after' => __('recruitment_validation.interview.future_start')];
    }

    public function rules(): array
    {
        $location = Fields::text(500)->nullable();
        $start = FluentRule::date()->requiredUnless('status', InterviewStatus::Cancelled->value, InterviewStatus::Completed->value)->after('now');
        $end = FluentRule::date()->bail()->requiredUnless('status', InterviewStatus::Cancelled->value, InterviewStatus::Completed->value)->rule(new ValidInterviewPeriod);
        if ($this->filled('interview_type')) {
            $offset = 'regex:/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})\z/';
            $start->rule($offset);
            $end->rule($offset);
        }

        return [
            'starts_at' => $start,
            'ends_at' => $end,
            'timezone' => Fields::text(80)->nullable()->requiredWith('interview_type')->rule('timezone:all_with_bc'),
            'interview_type' => FluentRule::enum(InterviewType::class)->sometimes(),
            'title' => Fields::text(150)->nullable()->requiredWith('interview_type'),
            'format' => FluentRule::enum(InterviewFormat::class)->requiredUnless('status', InterviewStatus::Cancelled->value, InterviewStatus::Completed->value),
            'location' => $this->input('format') === InterviewFormat::Remote->value ? $location->rule('url:https')->rule(new SafeUrl)
                : $location->requiredIf('interview_type', InterviewType::Onsite->value),
            'meeting_url' => Fields::text(500)->nullable()->requiredIf('interview_type', InterviewType::Online->value)->rule(new SafeUrl),
            'contact' => Fields::text(255)->nullable(),
            'description' => Fields::text(5000)->nullable(),
            'candidate_message' => Fields::text(5000)->nullable(),
            'interviewers' => FluentRule::list()->sometimes()->children(['*' => Fields::id()->required()->distinct()]),
            'instructions' => Fields::text(InterviewSchedule::INSTRUCTIONS_LIMIT)->nullable(),
            'instructions_document' => FluentRule::array(['type', 'content'])->nullable(),
            'organizer_id' => Fields::id()->nullable(),
        ];
    }
}
