<?php

namespace App\Actions\Interviews;

use App\Enums\Interviews\InterviewStatus;
use App\Models\Interviews\RecruitmentInterview;
use App\Queries\Interviews\InterviewQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final readonly class CancelInterview
{
    public function __construct(private InterviewQuery $query) {}

    public function handle(RecruitmentScope $scope, int $id): RecruitmentInterview
    {
        return DB::transaction(function () use ($scope, $id) {
            $record = $this->query->companyInterviews($scope, CompanyAccess::INTERVIEWS_MANAGE)->lockForUpdate()->findOrFail($id);
            if ($record->status !== InterviewStatus::Cancelled->value) {
                $record->update(['status' => InterviewStatus::Cancelled->value, 'proposed_at' => null]);
                RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'interview.cancelled', 'interview', $record->id);
            }

            return $record;
        }, attempts: 3);
    }
}
