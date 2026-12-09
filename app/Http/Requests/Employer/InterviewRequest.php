<?php

namespace App\Http\Requests\Employer;

use App\Rules\SafeUrl;
use App\Support\Companies\CompanyAccess;
use App\Validation\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class InterviewRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::INTERVIEWS_MANAGE;

    public function rules(): array
    {
        $creates = $this->isMethod('POST');
        $application = Fields::id();
        $location = Fields::text(500)->nullable();
        $status = FluentRule::field()->in(['invited', 'cancelled', 'completed']);

        return [
            'application_id' => $creates ? $application->required() : $application->prohibited(),
            'starts_at' => FluentRule::date()->requiredUnless('status', 'cancelled', 'completed')->after('now'),
            'ends_at' => FluentRule::date()->requiredUnless('status', 'cancelled', 'completed')->after('starts_at'),
            'timezone' => FluentRule::field()->sometimes()->nullable()->rule('timezone'),
            'format' => FluentRule::field()->requiredUnless('status', 'cancelled', 'completed')->in(['remote', 'onsite', 'phone']),
            'location' => $this->input('format') === 'remote' ? $location->rule('url:https')->rule(new SafeUrl) : $location,
            'contact' => Fields::text(255)->nullable(),
            'instructions' => Fields::text(4000)->nullable(),
            'organizer_id' => Fields::id()->nullable(),
            'status' => $creates ? $status->prohibited() : $status->sometimes(),
        ];
    }
}
