<?php

namespace App\Actions\AtsPipeline;

use App\Exceptions\ApiProblem;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Queries\Applications\ApplicationQuery;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final class AssignApplication
{
    public function handle(RecruitmentScope $scope, int $application, ?int $assignedTo): Application
    {
        return DB::transaction(function () use ($scope, $application, $assignedTo) {
            $record = ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->lockForUpdate()->findOrFail($application);
            ApiProblem::when($record->withdrawn_at !== null, 409, 'recruitment_validation.pipeline.withdrawn');
            $scope->assertAssignable($assignedTo, $record->job_id);
            $previous = $record->assigned_to === null ? null : (int) $record->assigned_to;
            if ($previous === $assignedTo) {
                return $record;
            }

            $stages = RecruitmentStage::forCompany($scope->company->id);
            $now = now();
            $case = RecruitmentCase::query()->where('application_id', $record->id);
            if ($case->exists()) {
                $case->update(['assigned_to' => $assignedTo, 'updated_at' => $now]);
            } else {
                RecruitmentCase::query()->insert([
                    'application_id' => $record->id, 'company_id' => $scope->company->id,
                    'stage_key' => RecruitmentStage::currentKey($record, $stages), 'public_status' => $record->status->value,
                    'assigned_to' => $assignedTo, 'stage_changed_at' => $record->created_at,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'application.assigned', 'application', $record->id, ['assigned_to' => $assignedTo]);

            return ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->findOrFail($application);
        }, attempts: 3);
    }
}
