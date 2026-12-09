<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use App\Support\BooleanSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SkillController extends Controller
{
    /**
     * Up to 20 skills whose name contains `query` (matched literally, so `C#`, `C++` and `100%` work).
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['query' => 'nullable|string|max:100']);
        $term = trim((string) $request->input('query'));

        $skills = Skill::query()
            ->when($term !== '', fn ($q) => BooleanSearch::whereContains($q, 'name', $term))
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json($skills);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:100|unique:skills,name']);
        $skill = Skill::create(['name' => trim($validated['name'])]);

        return response()->json($skill, 201);
    }
}
