<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\UpdateProfileRequest;
use App\Http\Resources\Candidate\CandidatePrivateResource;
use App\Models\Candidate\Profile;
use App\Support\Candidates\CareerProfile;
use App\Support\Candidates\ProfileTaxonomy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController
{
    public function show(Request $request): CandidatePrivateResource
    {
        return new CandidatePrivateResource(CareerProfile::describe($request->user()));
    }

    public function update(UpdateProfileRequest $request): CandidatePrivateResource
    {
        $user = $request->user();
        $changes = $request->validated();

        DB::transaction(function () use ($user, $changes) {
            $profile = Profile::query()->firstOrNew(['user_id' => $user->id]);
            $data = $profile->data ?? [];

            if (isset($changes['preferences'])) {
                $changes['preferences'] = array_replace($data['preferences'] ?? [], $changes['preferences']);
            }

            $profile->data = ProfileTaxonomy::withLocation(array_replace($data, $changes), $changes, $data);
            $profile->save();
        }, attempts: 3);

        return new CandidatePrivateResource(CareerProfile::describe($user));
    }
}
