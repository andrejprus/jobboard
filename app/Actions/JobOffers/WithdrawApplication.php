<?php

namespace App\Actions\JobOffers;

use App\Exceptions\ApiProblem;
use App\Models\Applications\Application;
use App\Models\Users\User;
use App\Services\Applications\Applications;
use App\Services\JobOffers\OfferLifecycle;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final readonly class WithdrawApplication
{
    public function __construct(private OfferLifecycle $offers) {}

    public function handle(User $candidate, int $id): Application
    {
        return DB::transaction(function () use ($candidate, $id): Application {
            $application = $candidate->applications()->with('job.company')->lockForUpdate()->findOrFail($id);
            if ($application->withdrawn_at) {
                return $application;
            }

            Applications::attachHistory(new Collection([$application]));
            ApiProblem::unless(Applications::canWithdraw($application, Applications::publicStatus($application)), 409, 'jobboard_messages.application_cannot_withdraw');
            $application->forceFill(['withdrawn_at' => now()])->save();
            $this->offers->withdrawWithApplication($application);

            return $application;
        }, attempts: 3);
    }
}
