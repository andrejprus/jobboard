<?php

namespace App\Actions\CandidateProfiles;

use App\Actions\Localization\UpdatePreferredLocale;
use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\JobCategories\OccupationPath;
use Illuminate\Support\Facades\DB;

final class UpdateCareerProfile
{
    public function __construct(private readonly UpdatePreferredLocale $updateLocale) {}

    public function __invoke(User $user, array $changes, ?string $preferredLocale = null): Profile
    {
        $profile = DB::transaction(function () use ($user, $changes, $preferredLocale) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($user->isSeeker() && ! $user->isBlocked(), 403);
            $profile = Profile::query()->lockForUpdate()->firstOrCreate(['user_id' => $user->id], ['data' => []]);
            $data = $profile->data ?? [];

            if (isset($changes['preferences'])) {
                $changes['preferences'] = array_replace($data['preferences'] ?? [], $changes['preferences']);
            }

            $changes = OccupationPath::codes($changes, $data);
            $profile->data = ProfileTaxonomy::withLocation(array_replace($data, $changes), $changes, $data);
            $profile->save();
            if ($preferredLocale !== null) {
                ($this->updateLocale)($user, $preferredLocale);
            }

            return $profile;
        }, attempts: 3);

        if ($preferredLocale !== null) {
            $user->preferred_locale = $preferredLocale;
        }

        return $profile;
    }
}
