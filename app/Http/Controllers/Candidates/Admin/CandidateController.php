<?php

namespace App\Http\Controllers\Candidates\Admin;

use App\Actions\Candidates\AccessCandidateContacts;
use App\Actions\Candidates\ModerateCandidate;
use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Http\Requests\Candidates\AdminCandidateCatalogRequest;
use App\Http\Requests\Moderation\ModerateCandidateRequest;
use App\Http\Resources\Candidates\Admin\CandidateAdminDetailResource;
use App\Http\Resources\Candidates\Admin\CandidateAdminResource;
use App\Queries\Candidates\AdminCandidateCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class CandidateController
{
    public function index(AdminCandidateCatalogRequest $request, AdminCandidateCatalog $catalog): AnonymousResourceCollection
    {
        return CandidateAdminResource::collection($catalog->paginate($request->validated(), $request->pageSize(), $request->pageNumber())->withQueryString());
    }

    public function show(int $candidate, AdminCandidateCatalog $catalog): CandidateAdminDetailResource
    {
        return new CandidateAdminDetailResource($catalog->details($candidate));
    }

    public function update(
        ModerateCandidateRequest $request,
        int $candidate,
        ModerateCandidate $moderate,
        AdminCandidateCatalog $catalog,
    ): CandidateAdminDetailResource {
        $moderate($request->user(), $candidate, $request->safe()->boolean('hidden'), $request->validated('note'));

        return new CandidateAdminDetailResource($catalog->details($candidate));
    }

    public function contacts(SensitiveAccessRequest $request, int $candidate, AccessCandidateContacts $access): JsonResponse
    {
        return response()->json(['data' => $access($candidate, $request->validated('justification'))])
            ->header('Cache-Control', 'no-store');
    }
}
