<?php

namespace App\Http\Controllers\CandidateProfiles;

use App\Actions\CandidateProfiles\ReplaceProfileSkills;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\UpdateSkillsRequest;
use App\Models\Skills\Skill;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    /**
     * Replace the signed-in user's skills with the given ids (an empty array clears them).
     */
    public function updateSkills(UpdateSkillsRequest $request, ReplaceProfileSkills $replace): JsonResponse
    {
        $skills = $replace($request->user(), $request->validated('skills'));

        return response()->json([
            'message' => __('jobboard_messages.skills_updated'),
            'skills' => $skills->map(fn (Skill $skill) => $skill->only(['id', 'name']))->values(),
        ]);
    }
}
