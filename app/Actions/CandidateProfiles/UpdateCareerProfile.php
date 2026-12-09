<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use Illuminate\Support\Facades\DB;

final class UpdateCareerProfile
{
    public function __invoke(User $user, array $changes): Profile
    {
        return DB::transaction(function () use ($user, $changes) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($user->isSeeker() && ! $user->isBlocked(), 403);
            $profile = Profile::query()->lockForUpdate()->firstOrCreate(['user_id' => $user->id], ['data' => []]);
            $data = $profile->data ?? [];

            if (isset($changes['preferences'])) {
                $changes['preferences'] = array_replace($data['preferences'] ?? [], $changes['preferences']);
            }

            $profile->data = ProfileTaxonomy::withLocation(array_replace($data, $changes), $changes, $data);
            $profile->save();

            return $profile;
        }, attempts: 3);
    }
}
