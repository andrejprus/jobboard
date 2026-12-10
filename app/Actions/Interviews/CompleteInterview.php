<?php

namespace App\Actions\Interviews;

use App\Enums\Interviews\InterviewStatus;
use App\Exceptions\ApiProblem;
use App\Models\Interviews\RecruitmentInterview;
use App\Queries\Interviews\InterviewQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final readonly class CompleteInterview
{
    public function __construct(private InterviewQuery $query) {}

    public function handle(RecruitmentScope $scope, int $id): RecruitmentInterview
    {
        return DB::transaction(function () use ($scope, $id) {
            $record = $this->query->companyInterviews($scope, CompanyAccess::INTERVIEWS_MANAGE)->lockForUpdate()->findOrFail($id);
            ApiProblem::when(
                $record->starts_at->isFuture() || $record->status === InterviewStatus::Cancelled->value,
                409,
                'recruitment_validation.interview.completion_date',
            );

            if ($record->status !== InterviewStatus::Completed->value) {
                $record->update(['status' => InterviewStatus::Completed->value, 'proposed_at' => null]);
                RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'interview.completed', 'interview', $record->id);
            }

            return $record;
        }, attempts: 3);
    }
}
