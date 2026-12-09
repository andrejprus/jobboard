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
use Illuminate\Support\Facades\DB;

class SkillController extends Controller
{
    private const RESPONSE_FIELDS = ['id', 'name', 'created_at', 'updated_at'];

    /**
     * Up to 20 skills whose name contains `query` (matched literally, so `C#`, `C++` and `100%` work).
     */
    public function index(SearchSkillsRequest $request): JsonResponse
    {
        $term = trim((string) $request->validated('query'));

        $skills = Skill::query()->whereIn('id', NativeReferences::active(DB::table('skills'), 'skills', 'skills')->select('id'))
            ->when($term !== '', fn ($q) => BooleanSearch::whereContains($q, 'name', $term))
            ->orderBy('name')
            ->limit(20)
            ->get(self::RESPONSE_FIELDS)
            ->map(fn (Skill $skill) => $skill->only(self::RESPONSE_FIELDS));

        return response()->json($skills);
    }

    public function store(CreateSkillRequest $request, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validated();
        $skill = Skill::create(['name' => trim($validated['name'])]);
        $audit->record('references.created', $skill, ['kind' => 'skills']);

        return response()->json($skill->only(self::RESPONSE_FIELDS), 201);
    }
}
