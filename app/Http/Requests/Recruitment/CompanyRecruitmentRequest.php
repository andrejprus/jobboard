<?php

namespace App\Http\Requests\Recruitment;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\RuleSet;

abstract class CompanyRecruitmentRequest extends FormRequest
{
    use HasFluentRules;

    protected const ?string ABILITY = null;

    private RecruitmentScope $recruitmentScope;

    public function authorize(CompanyContext $context): bool
    {
        $actor = $this->user();
        abort_unless($actor instanceof User, 403);

        $selection = RuleSet::from([
            ...CompanyFilterRequest::companyRules(),
            'include' => FluentRule::field()->missing(),
        ])->validate($this->only('company_id', 'include'));
        $companyId = isset($selection['company_id']) ? (int) $selection['company_id'] : null;
        $company = $context->require($actor, $companyId, static::ABILITY);
        $this->recruitmentScope = new RecruitmentScope($company, $actor);

        return true;
    }

    public function scope(): RecruitmentScope
    {
        return $this->recruitmentScope;
    }
}
