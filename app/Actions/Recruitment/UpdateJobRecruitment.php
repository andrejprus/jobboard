<?php

namespace App\Actions\Recruitment;

use App\Enums\Jobs\JobPriority;
use App\Exceptions\ApiProblem;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UpdateJobRecruitment
{
    /** @param  array{assigned_to?: int|null, priority?: JobPriority, openings?: int}  $data */
    public function handle(RecruitmentScope $scope, int $job, array $data): void
    {
        DB::transaction(function () use ($scope, $job, $data): void {
            $current = $scope->jobs(CompanyAccess::JOBS_MANAGE)->lockForUpdate()->findOrFail($job);
            $actor = $scope->actor->fresh();
            abort_unless($actor !== null, 403);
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
            $previous = RecruitmentJobDetail::query()->where($keys)->first(['assigned_to', 'priority', 'openings']);
            $original = $previous?->getRawOriginal() ?? ['assigned_to' => null, 'priority' => JobPriority::Normal->value, 'openings' => 1];
            if (isset($data['priority'])) {
                $data['priority'] = $data['priority']->value;
            }
            $values = array_replace($original, $data);
            if ($values == $original) {
                return;
            }

            RecruitmentJobDetail::query()->upsert([[
                ...$keys, ...$values, 'created_at' => now(), 'updated_at' => now(),
            ]], ['job_id'], ['assigned_to', 'priority', 'openings', 'updated_at']);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'job.recruitment_updated', 'job', $job, $data);
        }, attempts: 5);
    }
}
