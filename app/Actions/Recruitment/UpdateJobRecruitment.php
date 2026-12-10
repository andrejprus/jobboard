<?php

namespace App\Actions\Recruitment;

use App\Exceptions\ApiProblem;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UpdateJobRecruitment
{
    public function handle(RecruitmentScope $scope, int $job, array $data): void
    {
        DB::transaction(function () use ($scope, $job, $data): void {
            $current = $scope->jobs(CompanyAccess::JOBS_MANAGE)->lockForUpdate()->findOrFail($job);
            $actor = $scope->actor->fresh();
            abort_unless($actor, 403);
            Gate::forUser($actor)->authorize('update', $current);
            $scope = new RecruitmentScope($current->company, $actor);
            ApiProblem::when($current->archived_at !== null, 422, 'jobboard_validation.job_archive_copy');
            if ($data === []) {
                return;
            }

            if (array_key_exists('assigned_to', $data)) {
                $scope->assertAssignable(isset($data['assigned_to']) ? (int) $data['assigned_to'] : null, $job);
            }
            $keys = ['job_id' => $job, 'company_id' => $scope->company->id];
            $previous = DB::table('recruitment_job_details')->where($keys)->first(['assigned_to', 'priority', 'openings']);
            $original = $previous === null ? ['assigned_to' => null, 'priority' => 'normal', 'openings' => 1] : (array) $previous;
            $values = array_replace($original, $data);
            if ($values == $original) {
                return;
            }

            DB::table('recruitment_job_details')->upsert([[
                ...$keys, ...$values, 'created_at' => now(), 'updated_at' => now(),
            ]], ['job_id'], ['assigned_to', 'priority', 'openings', 'updated_at']);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'job.recruitment_updated', 'job', $job, $data);
        }, attempts: 5);
    }
}
