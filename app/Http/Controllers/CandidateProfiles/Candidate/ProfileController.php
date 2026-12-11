<?php

namespace App\Http\Controllers\CandidateProfiles\Candidate;

use App\Actions\CandidateProfiles\UpdateCareerProfile;
use App\Http\Requests\CandidateProfiles\UpdateProfileRequest;
use App\Http\Resources\CandidateProfiles\Candidate\CandidatePrivateResource;
use App\Queries\CandidateProfiles\CareerProfile;
use Illuminate\Http\Request;

class ProfileController
{
    public function __construct(private readonly CareerProfile $career) {}

    public function show(Request $request): CandidatePrivateResource
    {
        return new CandidatePrivateResource($this->career->describeForEdit($request->user()));
    }

    public function update(UpdateProfileRequest $request, UpdateCareerProfile $update): CandidatePrivateResource
    {
        $user = $request->user();
        $update($user, $request->changes(), $request->preferredLocale());

        return new CandidatePrivateResource($this->career->describeForEdit($user));
    }
}
