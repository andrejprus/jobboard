<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * Replace the signed-in user's skills with the given ids (an empty array clears them).
     */
    public function updateSkills(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'skills' => 'present|array',
            'skills.*' => 'integer|distinct|exists:skills,id',
        ]);

        $user = $request->user();
        $user->skills()->sync($validated['skills']);

        return response()->json([
            'message' => 'Skills updated successfully.',
            'skills' => $user->skills()->orderBy('skills.name')->get()
                ->map(fn (Skill $skill) => ['id' => $skill->id, 'name' => $skill->name])
                ->values(),
        ]);
    }
}
