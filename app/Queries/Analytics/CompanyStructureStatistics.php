<?php

namespace App\Queries\Analytics;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;

final class CompanyStructureStatistics
{
    /** Company-wide counts require access beyond a restricted set of assigned vacancies. */
    public function read(RecruitmentScope $scope): ?array
    {
        if (CompanyAccess::isAssignedOnly($scope->actor, $scope->company)) {
            return null;
        }

        $company = $scope->company;
        $company->loadCount([
            'offices as locations_count' => fn (Builder $office) => $office->where('is_active', true),
            'departments as departments_count' => fn (Builder $department) => $department->where('is_active', true),
            'members as active_recruiters_count' => fn (Builder $member) => $member->where('active', true)
                ->whereIn('role', [TeamMemberRole::Recruiter, TeamMemberRole::HrManager])
                ->whereHas('user', fn (Builder $actor) => $actor->accountAvailable()),
        ]);

        return [
            'locations_count' => (int) $company->locations_count,
            'departments_count' => (int) $company->departments_count,
            'active_recruiters_count' => (int) $company->active_recruiters_count,
        ];
    }
}
