<?php

namespace App\Http\Requests\Recruitment;

use App\Models\JobCategories\Category;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use SanderMuller\FluentValidation\FluentRule;

final class StoreScorecardTemplateRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::SCORECARDS_WRITE;

    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);

        return $this->scope()->can(CompanyAccess::STAGES_MANAGE);
    }

    public function rules(): array
    {
        return [
            'name' => FluentRule::string()->required()->max(150),
            'category_id' => FluentRule::integer()->nullable()->exists(Category::class, 'id'),
            'criteria' => FluentRule::array()->required()->between(1, 15)
                ->each(FluentRule::string()->required()->distinct()->max(100)),
        ];
    }
}
