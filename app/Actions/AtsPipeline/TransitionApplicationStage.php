<?php

namespace App\Actions\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use Illuminate\Support\Facades\DB;

final class TransitionApplicationStage
{
    public static function recordView(Application $application, int $companyId, int $actorId, string $stage): void
    {
        $event = [
            'application_id' => $application->id, 'company_id' => $companyId,
            'actor_id' => $actorId, 'from_stage' => $stage, 'to_stage' => $stage,
            'public_status' => ApplicationStatus::Viewed->value,
        ];
        if (! DB::table('recruitment_stage_transitions')->where($event)->exists()) {
            DB::table('recruitment_stage_transitions')->insert([...$event, 'created_at' => now()]);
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
        $case = DB::table('recruitment_cases')->where($key);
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
            DB::table('recruitment_cases')->insert([...$key, ...$values, 'created_at' => $changed]);
        }

        DB::table('recruitment_stage_transitions')->insert([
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
