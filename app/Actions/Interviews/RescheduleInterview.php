<?php

namespace App\Actions\Interviews;

use App\Data\Interviews\InterviewSchedule;
use App\Models\Interviews\RecruitmentInterview;
use App\Queries\Interviews\InterviewQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Interviews\InterviewScheduling;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final readonly class RescheduleInterview
{
    public function __construct(private InterviewQuery $query, private InterviewScheduling $scheduling) {}

    public function handle(RecruitmentScope $scope, int $id, InterviewSchedule $data): RecruitmentInterview
    {
        return DB::transaction(function () use ($scope, $id, $data) {
            $interview = $this->query->companyInterviews($scope, CompanyAccess::INTERVIEWS_MANAGE)->lockForUpdate()->findOrFail($id);

            return $this->scheduling->save($scope, $interview, $data);
        }, attempts: 3);
    }
}
