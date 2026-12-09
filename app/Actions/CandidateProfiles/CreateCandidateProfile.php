<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use Illuminate\Support\Facades\DB;

final class CreateCandidateProfile
{
    public function __invoke(User $candidate, ?int $regionId = null, ?int $cityId = null): Profile
    {
        return DB::transaction(function () use ($candidate, $regionId, $cityId) {
            $candidate = User::query()->lockForUpdate()->findOrFail($candidate->id);
            abort_unless($candidate->isSeeker() && ! $candidate->isBlocked(), 403);

            return $candidate->careerProfile()->firstOrCreate([], function () use ($candidate, $regionId, $cityId) {
                $identity = [
                    'first_name' => $candidate->first_name,
                    'last_name' => $candidate->last_name,
                    'country_code' => $candidate->country_code,
                    'region_id' => $regionId,
                    'city_id' => $cityId,
                    'locale' => $candidate->preferred_locale,
                ];

                return ['data' => ProfileTaxonomy::withLocation($identity, $identity)];
            });
        }, attempts: 3);
    }
}
