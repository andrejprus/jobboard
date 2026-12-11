<?php

namespace App\Queries\TalentPools;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Models\Users\User;
use App\Queries\Avatars\VisibleAvatar;
use App\Services\Avatars\AvatarUrls;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class TalentPoolQuery
{
    /** @return LengthAwarePaginator<int, RecruitmentTalentList> */
    public function lists(Company $company, int $page): LengthAwarePaginator
    {
        return $this->companyLists($company)->orderBy('name')->orderBy('id')->paginate(25, ['id', 'name', 'category'], page: $page);
    }

    /** @return LengthAwarePaginator<int, RecruitmentTalentEntry> */
    public function entryPage(RecruitmentScope $scope, int $list, int $page): LengthAwarePaginator
    {
        $this->assertList($scope->company, $list);

        $results = $this->entries($scope, $list)->withAggregate('application as candidate_id', 'user_id')
            ->orderBy('candidate_name')->orderBy('id')->paginate(25, page: $page);
        $visible = VisibleAvatar::candidates($scope->actor, $scope->company)
            ->whereKey($results->getCollection()->pluck('candidate_id')->unique()->all())->pluck((new User)->getQualifiedKeyName())->flip();

        return $results->through(fn (RecruitmentTalentEntry $entry): RecruitmentTalentEntry => $entry->setAttribute(
            'candidate_avatar_url',
            $visible->has($entry->getAttribute('candidate_id')) ? AvatarUrls::companyCandidate($entry->getAttribute('candidate_id'), $scope->company->id) : null,
        ));
    }

    public function assertList(Company $company, int $list): void
    {
        abort_unless($this->companyLists($company)->where('id', $list)->exists(), 404);
    }

    /** @return Builder<RecruitmentTalentList> */
    public function companyLists(Company $company): Builder
    {
        return RecruitmentTalentList::query()->whereBelongsTo($company);
    }

    /** @return Builder<RecruitmentTalentEntry> */
    public function entries(RecruitmentScope $scope, int $list): Builder
    {
        $application = new Application;
        $entry = new RecruitmentTalentEntry;
        $permitted = $scope->applications(CompanyAccess::TALENT_MANAGE)->select($application->getQualifiedKeyName());
        $visible = CandidateVisibility::query($scope->company)->select((new User)->getQualifiedKeyName());
        $candidate = User::query()->select('name')->whereIn('id', Application::query()
            ->whereColumn($application->getQualifiedKeyName(), $entry->qualifyColumn('application_id'))->select('user_id'))->limit(1);

        return RecruitmentTalentEntry::query()->where('list_id', $list)->where('retain_until', '>', now())
            ->whereIn('application_id', $permitted)->whereHas('application', fn (Builder $applications) => $applications
            ->whereNull('withdrawn_at')->whereIn('user_id', $visible))
            ->select($entry->qualifyColumn('*'))->addSelect(['candidate_name' => $candidate]);
    }
}
