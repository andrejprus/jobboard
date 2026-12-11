<?php

namespace App\Actions\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Queries\Applications\ApplicationQuery;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final class MarkApplicationViewed
{
    public function handle(RecruitmentScope $scope, int $application): void
    {
        DB::transaction(function () use ($scope, $application): void {
            $record = ApplicationQuery::withCases($scope, CompanyAccess::APPLICATIONS_MANAGE)->lockForUpdate()->findOrFail($application);
            if ($record->withdrawn_at !== null || $record->recruitmentStatus() !== ApplicationStatus::Pending) {
                return;
            }

            $changed = now();
            $stage = RecruitmentStage::currentKey($record, RecruitmentStage::forCompany($scope->company->id));
            $key = ['application_id' => $record->id];
            $case = RecruitmentCase::query()->where($key);
            if ($case->exists()) {
                $case->update(['public_status' => ApplicationStatus::Viewed->value, 'updated_at' => $changed]);
            } else {
                RecruitmentCase::query()->insert([
                    ...$key, 'company_id' => $scope->company->id, 'stage_key' => $stage,
                    'stage_changed_at' => $record->created_at, 'public_status' => ApplicationStatus::Viewed->value,
                    'created_at' => $changed, 'updated_at' => $changed,
                ]);
            }
            TransitionApplicationStage::recordView($record, $scope->company->id, $scope->actor->id, $stage);
        }, attempts: 3);
    }
}
