<?php

namespace App\Queries\Applications;

use App\Models\Applications\Application;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class ApplicationQuery
{
    public static function withCases(RecruitmentScope $scope, string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return $scope->applicationsWithCases($ability);
    }

    public static function cards(RecruitmentScope $scope, string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return self::withCases($scope, $ability)->with(['job:id,title,slug', 'user:id,name']);
    }

    /** @return Collection<int, Application> */
    public function recent(RecruitmentScope $scope, int $limit): Collection
    {
        return self::cards($scope)->latest('applications.created_at')->orderByDesc('applications.id')->limit($limit)->get();
    }
}
