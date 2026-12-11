<?php

namespace App\Actions\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentStageTransition;

final class TransitionApplicationStage
{
    public static function recordView(Application $application, int $companyId, int $actorId, string $stage): void
    {
        $event = [
            'application_id' => $application->id, 'company_id' => $companyId,
            'actor_id' => $actorId, 'from_stage' => $stage, 'to_stage' => $stage,
            'public_status' => ApplicationStatus::Viewed->value,
        ];
        if (! RecruitmentStageTransition::query()->where($event)->exists()) {
            RecruitmentStageTransition::query()->insert([...$event, 'created_at' => now()]);
        }
    }

    public static function record(
        Application $application,
        int $companyId,
        int $actorId,
        string $previousStage,
        string $stage,
        ApplicationStatus $status,
        ?string $closingReason = null,
        ?int $closingReasonReferenceId = null,
    ): void {
        $previousStatus = $application->recruitmentStatus();
        if ($previousStage === $stage && $previousStatus === $status) {
            return;
        }

        $changed = now();
        $key = ['application_id' => $application->id];
        $case = RecruitmentCase::query()->where($key);
        $values = [
            'company_id' => $companyId,
            'stage_key' => $stage,
            'public_status' => $status->value,
            'closing_reason' => $closingReason,
            'closing_reason_reference_id' => $closingReasonReferenceId,
            'stage_changed_at' => $changed,
            'updated_at' => $changed,
        ];
        if ($case->exists()) {
            $case->update($values);
        } else {
            RecruitmentCase::query()->insert([...$key, ...$values, 'created_at' => $changed]);
        }

        RecruitmentStageTransition::query()->insert([
            ...$key,
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'from_stage' => $previousStage,
            'to_stage' => $stage,
            'public_status' => $previousStatus === $status ? null : $status->value,
            'closing_reason_reference_id' => $closingReasonReferenceId,
            'created_at' => $changed,
        ]);
    }
}
