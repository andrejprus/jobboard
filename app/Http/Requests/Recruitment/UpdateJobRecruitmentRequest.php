<?php

namespace App\Http\Requests\Recruitment;

use App\Enums\Jobs\JobPriority;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateJobRecruitmentRequest extends CompanyRecruitmentRequest
{
    public function authorize(CompanyContext $context): bool
    {
        parent::authorize($context);
        $this->scope()->jobs(CompanyAccess::JOBS_MANAGE)->findOrFail((int) $this->route('job'), ['id']);

        return true;
    }

    public function rules(): array
    {
        return [
            'assigned_to' => FluentRule::integer()->sometimes()->nullable()->min(1),
            'priority' => FluentRule::enum(JobPriority::class)->sometimes()->required(),
            'openings' => FluentRule::integer()->sometimes()->required()->between(1, 10000),
        ];
    }

    /** @return array{assigned_to?: int|null, priority?: JobPriority, openings?: int} */
    public function recruitmentChanges(): array
    {
        $data = $this->validated();
        if (isset($data['assigned_to'])) {
            $data['assigned_to'] = (int) $data['assigned_to'];
        }
        if (isset($data['priority'])) {
            $data['priority'] = JobPriority::from($data['priority']);
        }
        if (isset($data['openings'])) {
            $data['openings'] = (int) $data['openings'];
        }

        return $data;
    }
}
