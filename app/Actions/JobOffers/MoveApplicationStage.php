<?php

namespace App\Actions\JobOffers;

use App\Actions\AtsPipeline\TransitionApplicationStage;
use App\Models\Applications\Application;
use App\Queries\Applications\ApplicationQuery;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MoveApplicationStage
{
    public function handle(RecruitmentScope $scope, int $application, string $stageKey, ?string $closingReason = null): Application
    {
        return DB::transaction(function () use ($scope, $application, $stageKey, $closingReason) {
            $record = ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->lockForUpdate()->findOrFail($application);
            abort_if($record->withdrawn_at !== null, 409, __('recruitment_validation.pipeline.withdrawn'));
            $stages = RecruitmentStage::forCompany($scope->company->id);
            $stage = $stages->firstWhere('key', $stageKey);
            if ($stage === null) {
                throw ValidationException::withMessages(['stage_key' => __('recruitment_validation.pipeline.unknown_stage')]);
            }

            $previous = RecruitmentStage::currentKey($record, $stages);
            if ($previous === $stage['key']) {
                $record->setAttribute('stage_key', $previous);

                return $record;
            }

            $status = $stage['public_status'] ?? $record->public_status ?? $record->status;
            OfferLifecycle::assertManualStageAllowed($record, $scope->company->id, $status);
            TransitionApplicationStage::record(
                $record, $scope->company->id, $scope->actor->id, $previous, $stage['key'], $status,
                in_array($status, ['closed', 'rejected'], true) ? $closingReason : null,
            );

            return ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->findOrFail($application);
        }, attempts: 3);
    }
}
