<?php

namespace App\Http\Requests\Recruitment;

use App\Actions\Recruitment\ManageScorecards;
use App\Enums\Recruitment\ScorecardRating;
use App\Models\Applications\Application;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use SanderMuller\FluentValidation\FluentRule;

final class SaveScorecardRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::SCORECARDS_WRITE;

    private Application $application;

    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);
        $this->application = $this->scope()->applications(CompanyAccess::SCORECARDS_WRITE)
            ->with('job:id,category_id')->findOrFail((int) $this->route('application'));

        return true;
    }

    public function application(): Application
    {
        return $this->application;
    }

    public function rules(): array
    {
        return [
            'template_id' => FluentRule::integer()->required(),
            'ratings' => FluentRule::array()->required()->between(1, 15)
                ->each(FluentRule::array(['criterion', 'score', 'comment', 'comment_document'])->required()->children([
                    'criterion' => FluentRule::string()->required()->distinct()->max(100),
                    'score' => FluentRule::integer()->required()->enum(ScorecardRating::class),
                    'comment' => FluentRule::string()->nullable()->max(ManageScorecards::COMMENT_LIMIT),
                    'comment_document' => FluentRule::array(['type', 'content'])->nullable(),
                ])),
        ];
    }
}
