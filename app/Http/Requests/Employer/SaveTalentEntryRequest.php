<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use Illuminate\Support\Facades\DB;
use SanderMuller\FluentValidation\FluentRule;

final class SaveTalentEntryRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::TALENT_MANAGE;

    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);
        abort_unless(DB::table('recruitment_talent_lists')->where('company_id', $this->scope()->company->id)
            ->where('id', $this->route('list'))->exists(), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'tags' => FluentRule::array()->nullable()->max(12)
                ->each(FluentRule::string()->required()->distinct()->max(40)),
            'note' => FluentRule::string()->nullable()->max(4000),
            'remind_at' => FluentRule::date()->nullable()->after('now')->beforeOrEqual('retain_until'),
            'retain_until' => FluentRule::date()->required()->afterToday()->beforeOrEqual(now()->addYear()->toDateString()),
        ];
    }
}
