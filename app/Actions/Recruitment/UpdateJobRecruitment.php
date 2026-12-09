<?php

namespace App\Actions\Recruitment;

use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final class UpdateJobRecruitment
{
    public function handle(RecruitmentScope $scope, int $job, array $data): void
    {
        $scope->assertAssignable(isset($data['assigned_to']) ? (int) $data['assigned_to'] : null, $job);
        DB::transaction(function () use ($scope, $job, $data) {
            DB::table('recruitment_job_details')->upsert([[
                ...$data, 'job_id' => $job, 'company_id' => $scope->company->id, 'created_at' => now(), 'updated_at' => now(),
            ]], ['job_id'], ['assigned_to', 'priority', 'openings', 'updated_at']);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'job.recruitment_updated', 'job', $job, $data);
        });
    }
}
