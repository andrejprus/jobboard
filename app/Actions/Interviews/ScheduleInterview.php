<?php

namespace App\Actions\Interviews;

use App\Data\Interviews\InterviewSchedule;
use App\Models\Interviews\RecruitmentInterview;
use App\Services\Interviews\InterviewScheduling;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final readonly class ScheduleInterview
{
    public function __construct(private InterviewScheduling $scheduling) {}

    public function handle(RecruitmentScope $scope, int $applicationId, InterviewSchedule $data): RecruitmentInterview
    {
        return DB::transaction(function () use ($scope, $applicationId, $data) {
            $interview = new RecruitmentInterview(['company_id' => $scope->company->id, 'application_id' => $applicationId]);

            return $this->scheduling->save($scope, $interview, $data);
        }, attempts: 3);
    }
}
