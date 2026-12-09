<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use SanderMuller\FluentValidation\FluentRule;

final class StoreApplicationNoteRequest extends CompanyRecruitmentRequest
{
    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);
        abort_unless($this->scope()->can(CompanyAccess::NOTES_VIEW), 403);
        $this->scope()->applications(CompanyAccess::APPLICATIONS_MANAGE)->findOrFail((int) $this->route('application'), ['id']);

        return true;
    }

    public function rules(): array
    {
        return [
            'body' => FluentRule::string()->required()->max(6000),
        ];
    }
}
