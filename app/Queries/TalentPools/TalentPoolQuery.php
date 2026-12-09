<?php

namespace App\Queries\TalentPools;

use App\Models\Companies\Company;
use App\Services\CandidateProfiles\CandidateVisibility;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class TalentPoolQuery
{
    /** @return LengthAwarePaginator<int, \stdClass> */
    public function lists(Company $company, int $page): LengthAwarePaginator
    {
        return $this->companyLists($company)->orderBy('name')->paginate(25, ['id', 'name', 'category'], page: $page);
    }

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function entryPage(RecruitmentScope $scope, int $list, int $page): LengthAwarePaginator
    {
        $this->assertList($scope->company, $list);

        return $this->entries($scope, $list)
            ->orderBy('users.name')->orderBy('recruitment_talent_entries.id')->paginate(25, page: $page);
    }

    public function assertList(Company $company, int $list): void
    {
        abort_unless($this->companyLists($company)->where('id', $list)->exists(), 404);
    }

    public function companyLists(Company $company): Builder
    {
        return DB::table('recruitment_talent_lists')->where('company_id', $company->id);
    }

    public function entries(RecruitmentScope $scope, int $list): Builder
    {
        return DB::table('recruitment_talent_entries')->where('list_id', $list)
            ->where('retain_until', '>', now())
            ->join('applications', 'applications.id', '=', 'recruitment_talent_entries.application_id')
            ->join('users', 'users.id', '=', 'applications.user_id')
            ->whereNull('applications.withdrawn_at')
            ->whereIn('applications.id', $scope->applications(CompanyAccess::TALENT_MANAGE)->select('applications.id'))
            ->whereIn('users.id', CandidateVisibility::query($scope->company)->select('users.id'))
            ->select(['recruitment_talent_entries.*', 'users.name as candidate_name']);
    }
}
