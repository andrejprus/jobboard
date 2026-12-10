<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobCommand;
use App\Models\Companies\Company;
use App\Models\Users\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final readonly class ApplyBulkJobCommand
{
    public function __construct(private ApplyJobCommand $update) {}

    /** @param list<int> $ids */
    public function handle(Company $company, User $actor, array $ids, JobCommand $command, ?CarbonInterface $deadline): int
    {
        return DB::transaction(function () use ($company, $actor, $ids, $command, $deadline): int {
            $jobs = $company->jobs()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($jobs->count() === count($ids), 404);
            foreach ($jobs as $job) {
                $this->update->handle($job, $actor, $command, $deadline);
            }

            return $jobs->count();
        }, attempts: 5);
    }
}
