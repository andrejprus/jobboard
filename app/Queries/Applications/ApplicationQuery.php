<?php

namespace App\Queries\Applications;

use App\Models\Applications\Application;
use App\Models\Users\User;
use App\Queries\Avatars\VisibleAvatar;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class ApplicationQuery
{
    /** @return Builder<Application> */
    public static function withCases(RecruitmentScope $scope, string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return $scope->applicationsWithCases($ability);
    }

    /** @return Builder<Application> */
    public static function cards(RecruitmentScope $scope, string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        $visible = VisibleAvatar::candidates($scope->actor, $scope->company)->select((new User)->qualifyColumn('id'));

        return self::withCases($scope, $ability)
            ->with(['job:id,title,slug,company_id', 'user:id,name'])
            ->withExists(['user as avatar_visible' => static fn (Builder $users) => $users->whereIn((new User)->qualifyColumn('id'), $visible)]);
    }

    /** @return Collection<int, Application> */
    public function recent(RecruitmentScope $scope, int $limit): Collection
    {
        return self::cards($scope)->latest((new Application)->qualifyColumn('created_at'))->orderByDesc((new Application)->qualifyColumn('id'))->limit($limit)->get();
    }
}
