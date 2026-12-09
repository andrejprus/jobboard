<?php

namespace App\Http\Controllers\Skills;

use App\Actions\Skills\CreateSkill;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\CreateSkillRequest;
use App\Http\Requests\Skills\SearchSkillsRequest;
use App\Http\Resources\Skills\SkillResource;
use App\Queries\Skills\SkillSearch;
use Illuminate\Http\JsonResponse;

class SkillController extends Controller
{
    public function index(SearchSkillsRequest $request, SkillSearch $skills): JsonResponse
    {
        return response()->json(SkillResource::collection($skills->search($request->validated('query')))->resolve($request));
    }

    public function store(CreateSkillRequest $request, CreateSkill $create): JsonResponse
    {
        return response()->json((new SkillResource($create->run($request->validated('name'))))->resolve($request), 201);
    }
}
