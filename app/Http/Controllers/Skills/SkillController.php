<?php

namespace App\Http\Controllers\Skills;

use App\Actions\Skills\CreateSkill;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\CreateSkillRequest;
use App\Http\Requests\Skills\SearchSkillsRequest;
use App\Http\Resources\Skills\SkillResource;
use App\Http\Resources\Support\UnwrappedResourceCollection;
use App\Queries\Skills\SkillSearch;
use Illuminate\Http\JsonResponse;

class SkillController extends Controller
{
    public function index(SearchSkillsRequest $request, SkillSearch $skills): UnwrappedResourceCollection
    {
        return new UnwrappedResourceCollection($skills->search($request->validated('query')), SkillResource::class);
    }

    public function store(CreateSkillRequest $request, CreateSkill $create): JsonResponse
    {
        return (new SkillResource($create->run($request->validated('name'))))->response()->setStatusCode(201);
    }
}
