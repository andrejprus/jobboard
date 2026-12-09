<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\CreateSkillRequest;
use App\Http\Requests\Users\SearchSkillsRequest;
use App\Models\Skill;
use App\Support\Audit\AuditLogger;
use App\Support\BooleanSearch;
use App\Support\Cabinets\NativeReferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SkillController extends Controller
{
    /**
     * Up to 20 skills whose name contains `query` (matched literally, so `C#`, `C++` and `100%` work).
     */
    public function index(SearchSkillsRequest $request): JsonResponse
    {
        $request->validated();
        $term = trim((string) $request->input('query'));

        $skills = Skill::query()->whereIn('id', NativeReferences::active(\Illuminate\Support\Facades\DB::table('skills'), 'skills', 'skills')->select('id'))
            ->when($term !== '', fn ($q) => BooleanSearch::whereContains($q, 'name', $term))
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json($skills);
    }

    public function store(CreateSkillRequest $request, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validated();
        $skill = Skill::create(['name' => trim($validated['name'])]);
        $audit->record('references.created', $skill, ['kind' => 'skills']);

        return response()->json($skill, 201);
    }
}
