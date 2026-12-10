<?php

namespace App\Http\Requests\TalentPools;

use App\Data\TalentPools\TalentPoolEntry;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use SanderMuller\FluentValidation\FluentRule;

final class SaveTalentEntryRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TALENT_MANAGE;

    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);
        app(TalentPoolQuery::class)->assertList($this->scope()->company, (int) $this->route('list'));

        return true;
    }

    public function rules(): array
    {
        return [
            'tags' => FluentRule::array()->nullable()->max(12)
                ->each(FluentRule::string()->required()->distinct()->max(40)),
            'note' => FluentRule::string()->nullable()->max(TalentPoolEntry::NOTE_LIMIT),
            'note_document' => FluentRule::array(['type', 'content'])->nullable(),
            'remind_at' => FluentRule::date()->nullable()->after('now')->beforeOrEqual('retain_until'),
            'retain_until' => FluentRule::date()->required()->afterToday()->beforeOrEqual(now()->addYear()->toDateString()),
        ];
    }
}
