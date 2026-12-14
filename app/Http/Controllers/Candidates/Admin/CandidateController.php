<?php

namespace App\Http\Controllers\Candidates\Admin;

use App\Actions\Candidates\AccessCandidateContacts;
use App\Actions\Candidates\ModerateCandidate;
use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Http\Requests\Candidates\AdminCandidateCatalogRequest;
use App\Http\Requests\Media\ImageVariantRequest;
use App\Http\Requests\Moderation\ModerateCandidateRequest;
use App\Http\Resources\Candidates\Admin\CandidateAdminDetailResource;
use App\Http\Resources\Candidates\Admin\CandidateAdminResource;
use App\Http\Resources\Candidates\Admin\CandidateContactResource;
use App\Http\Responses\AvatarImage;
use App\Queries\CandidateProfiles\ProfileAssetQuery;
use App\Queries\Candidates\AdminCandidateCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CandidateController
{
    public function index(AdminCandidateCatalogRequest $request, AdminCandidateCatalog $catalog): AnonymousResourceCollection
    {
        return CandidateAdminResource::collection($catalog->paginate($request->validated(), $request->pageSize(), $request->pageNumber())->withQueryString());
    }

    public function avatar(ImageVariantRequest $request, int $candidate, AdminCandidateCatalog $catalog, ProfileAssetQuery $assets): StreamedResponse
    {
        $catalog->ensureCandidate($candidate);
        $response = AvatarImage::forProfile($assets->avatar($candidate), $request->safe()->nullableInteger('w'));
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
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
        return (new CandidateContactResource($access($candidate, $request->validated('justification'))))->response()
            ->header('Cache-Control', 'no-store');
    }
}
