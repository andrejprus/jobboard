<?php

namespace App\Actions\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentStageDefinition;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdatePipelineStages
{
    /** @param  list<array{key: string, name: string, public_status: ?ApplicationStatus}>  $stages */
    public function handle(RecruitmentScope $scope, array $stages): Collection
    {
        $company = $scope->company;

        DB::transaction(function () use ($company, $stages, $scope) {
            $keys = array_column($stages, 'key');
            if (RecruitmentCase::query()->where('company_id', $company->id)->whereNotIn('stage_key', $keys)->exists()) {
                throw ValidationException::withMessages(['stages' => __('recruitment_validation.pipeline.stage_in_use')]);
            }
            $rows = [];
            foreach ($stages as $position => $stage) {
                $rows[] = [...$stage, 'public_status' => $stage['public_status']?->value, 'company_id' => $company->id, 'position' => $position];
            }
            RecruitmentStageDefinition::query()->whereBelongsTo($company)->whereNotIn('key', $keys)->delete();
            RecruitmentStageDefinition::query()->upsert($rows, ['company_id', 'key'], ['name', 'public_status', 'position']);
            RecruitmentActivity::record($company->id, $scope->actor->id, 'pipeline.stages_updated', 'company', $company->id, ['stages' => $keys]);
        });

        return RecruitmentStage::forCompany($company->id);
    }
}
