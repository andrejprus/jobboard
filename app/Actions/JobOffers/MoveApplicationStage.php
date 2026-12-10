<?php

namespace App\Actions\JobOffers;

use App\Actions\AtsPipeline\TransitionApplicationStage;
use App\Enums\Applications\ApplicationStatus;
use App\Exceptions\ApiProblem;
use App\Models\Applications\Application;
use App\Queries\Applications\ApplicationQuery;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class MoveApplicationStage
{
    public function __construct(private ReferenceCatalog $references) {}

    public function handle(RecruitmentScope $scope, int $application, string $stageKey, ?string $closingReason = null, ?string $reasonCode = null): Application
    {
        return DB::transaction(function () use ($scope, $application, $stageKey, $closingReason, $reasonCode) {
            $record = ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->lockForUpdate()->findOrFail($application);
            ApiProblem::when($record->withdrawn_at !== null || $record->recruitmentStatus() === ApplicationStatus::Withdrawn,
                409, 'recruitment_validation.pipeline.withdrawn');
            $stages = RecruitmentStage::forCompany($scope->company->id);
            $stage = $stages->firstWhere('key', $stageKey);
            if ($stage === null) {
                throw ValidationException::withMessages(['stage_key' => __('recruitment_validation.pipeline.unknown_stage')]);
            }

            $status = $stage['public_status'] ?? $record->recruitmentStatus();
            $canRecordReason = $status->acceptsClosingReason();
            $reasonId = null;
            if ($reasonCode !== null) {
                $reasonId = $canRecordReason
                    ? $this->references->entries('rejection_reasons')->select('registry.id')->where('registry.code', $reasonCode)->value('registry.id')
                    : null;
                if ($reasonId === null) {
                    throw ValidationException::withMessages(['closing_reason_code' => __('recruitment_validation.pipeline.closing_reason')]);
                }
            }

            $previous = RecruitmentStage::currentKey($record, $stages);
            if ($previous === $stage['key']) {
                $record->setAttribute('stage_key', $previous);

                return $record;
            }

            if (! RecruitmentStage::allowsManualMove($record)) {
                ApiProblem::unless($status === ApplicationStatus::Viewed, 409, 'recruitment_validation.pipeline.terminal');
                TransitionApplicationStage::recordView($record, $scope->company->id, $scope->actor->id, $previous);
                $record->setAttribute('stage_key', $previous);

                return $record;
            }
            ApiProblem::unless(RecruitmentStage::allowsManualStatus($record, $status), 409, 'recruitment_validation.pipeline.transition');
            OfferLifecycle::assertManualStageAllowed($record, $scope->company->id, $status);
            TransitionApplicationStage::record(
                $record, $scope->company->id, $scope->actor->id, $previous, $stage['key'], $status,
                $canRecordReason ? $closingReason : null, $reasonId === null ? null : (int) $reasonId,
            );

            return ApplicationQuery::cards($scope, CompanyAccess::APPLICATIONS_MANAGE)->findOrFail($application);
        }, attempts: 3);
    }
}
