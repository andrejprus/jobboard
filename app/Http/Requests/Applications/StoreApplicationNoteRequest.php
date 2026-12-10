<?php

namespace App\Http\Requests\Applications;

use App\Actions\Applications\AddApplicationNote;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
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
            'body' => FluentRule::string()->requiredWithout('body_document')->nullable()->max(AddApplicationNote::BODY_LIMIT),
            'body_document' => FluentRule::array(['type', 'content'])->nullable(),
        ];
    }
}
