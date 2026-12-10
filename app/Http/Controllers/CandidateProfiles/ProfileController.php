<?php

namespace App\Http\Controllers\CandidateProfiles;

use App\Actions\CandidateProfiles\ReplaceProfileSkills;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\UpdateSkillsRequest;
use App\Http\Resources\CandidateProfiles\ProfileSkillsResource;

class ProfileController extends Controller
{
    /**
     * Replace the signed-in user's skills with the given ids (an empty array clears them).
     */
    public function updateSkills(UpdateSkillsRequest $request, ReplaceProfileSkills $replace): ProfileSkillsResource
    {
        $skills = $replace($request->user(), $request->validated('skills'));

        return new ProfileSkillsResource($skills);
    }
}
