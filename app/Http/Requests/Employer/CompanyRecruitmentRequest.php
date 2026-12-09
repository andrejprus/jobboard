<?php

namespace App\Http\Requests\Employer;

use App\Models\User;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

abstract class CompanyRecruitmentRequest extends FormRequest
{
    use HasFluentRules;

    protected const ?string ABILITY = null;

    private RecruitmentScope $recruitmentScope;

    public function authorize(CompanyContext $context): bool
    {
        $company = $context->require(static::ABILITY);
        $actor = $this->user();
        abort_unless($actor instanceof User, 403);

        $this->recruitmentScope = new RecruitmentScope($company, $actor);

        return true;
    }

    public function scope(): RecruitmentScope
    {
        return $this->recruitmentScope;
    }
}
