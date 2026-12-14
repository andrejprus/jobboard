<?php

namespace App\Http\Requests\Jobs;

use App\Enums\Jobs\JobCommand;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Services\CompanyTeams\CompanyAccess;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rules\Enum;
use SanderMuller\FluentValidation\FluentRule;

final class BulkJobActionRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::JOBS_MANAGE;

    public function rules(): array
    {
        return [
            'job_ids' => FluentRule::array()->required()->min(1),
            'job_ids.*' => Fields::id()->distinct(),
            'action' => FluentRule::enum(JobCommand::class, fn (Enum $rule) => $rule->only(JobCommand::bulkCases()))->required(),
            'expires_at' => FluentRule::date()->nullable()->requiredIf('action', JobCommand::Extend->value)->after('now'),
        ];
    }

    /** @return list<int> */
    public function jobIds(): array
    {
        return array_values(array_map(intval(...), $this->validated('job_ids')));
    }

    public function command(): JobCommand
    {
        return JobCommand::from($this->validated('action'));
    }

    public function deadline(): ?CarbonInterface
    {
        return $this->command() === JobCommand::Extend ? Carbon::parse($this->validated('expires_at')) : null;
    }
}
