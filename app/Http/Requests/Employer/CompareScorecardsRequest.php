<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use SanderMuller\FluentValidation\FluentRule;

final class CompareScorecardsRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::SCORECARDS_WRITE;

    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);

        return $this->scope()->can(CompanyAccess::NOTES_VIEW);
    }

    public function rules(): array
    {
        return [
            'template_id' => FluentRule::integer()->required(),
            'application_ids' => FluentRule::array()->required()->between(2, 8)
                ->each(FluentRule::integer()->required()->distinct()),
        ];
    }
}
