<?php

namespace App\Support\Recruitment;

use App\Support\Companies\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final class ApplicationQuery
{
    public static function withCases(RecruitmentScope $scope, string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return $scope->applications($ability)
            ->leftJoin('recruitment_cases as cases', function (JoinClause $join) use ($scope) {
                $join->on('cases.application_id', '=', 'applications.id')->where('cases.company_id', $scope->company->id);
            })
            ->select([
                'applications.*', 'cases.stage_key', 'cases.public_status', 'cases.stage_changed_at',
                'cases.closing_reason', 'cases.assigned_to',
            ]);
    }

    public static function cards(RecruitmentScope $scope, string $ability = CompanyAccess::APPLICATIONS_VIEW): Builder
    {
        return self::withCases($scope, $ability)->with(['job:id,title,slug', 'user:id,name']);
    }
}
