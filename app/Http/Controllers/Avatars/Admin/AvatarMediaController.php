<?php

namespace App\Http\Controllers\Avatars\Admin;

use App\Actions\Avatars\Admin\AssignAvatar;
use App\Actions\Avatars\Admin\DeleteUploadedAvatar;
use App\Actions\Avatars\Admin\SyncTablerAvatars;
use App\Actions\Avatars\Admin\UploadAvatarAsset;
use App\Http\Requests\Avatars\Admin\AssignAvatarRequest;
use App\Http\Requests\Avatars\Admin\AvatarAssignmentsRequest;
use App\Http\Requests\Avatars\Admin\AvatarCatalogRequest;
use App\Http\Requests\Avatars\Admin\SyncAvatarCatalogRequest;
use App\Http\Requests\Avatars\Admin\UploadAvatarAssetRequest;
use App\Http\Requests\Media\ImageVariantRequest;
use App\Http\Resources\Avatars\Admin\AvatarAssetResource;
use App\Http\Resources\Avatars\Admin\AvatarAssignmentResource;
use App\Http\Resources\Avatars\Admin\AvatarAuditResource;
use App\Http\Resources\Avatars\Admin\AvatarSyncResource;
use App\Http\Responses\AvatarImage;
use App\Policies\Avatars\AvatarPolicy;
use App\Queries\Avatars\Admin\AvatarMediaCatalog;
use App\Services\Avatars\TablerAvatarCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AvatarMediaController
{
    public function index(AvatarCatalogRequest $request, AvatarMediaCatalog $catalog): AnonymousResourceCollection
    {
        $page = $catalog->assets(
            $request->validated('q'),
            $request->validated('usage'),
            $request->safe()->boolean('assignable'),
            $request->pageNumber(),
            $request->pageSize(),
        );

        return AvatarAssetResource::collection($page->appends($request->validated()));
    }

    public function store(UploadAvatarAssetRequest $request, UploadAvatarAsset $upload): AvatarAssetResource
    {
        return new AvatarAssetResource($upload($request->validated('image')));
    }

    public function destroy(int $asset, DeleteUploadedAvatar $delete): Response
    {
        $delete($asset);

        return response()->noContent();
    }

    public function preview(ImageVariantRequest $request, int $asset, AvatarMediaCatalog $catalog): StreamedResponse
    {
        return AvatarImage::preview($catalog->preview($asset), $request->safe()->nullableInteger('w'));
    }

    public function assignments(AvatarAssignmentsRequest $request, AvatarMediaCatalog $catalog, AvatarPolicy $policy): AnonymousResourceCollection
    {
        $page = $catalog->assignments(
            $request->validated('q'),
            $request->validated('status'),
            $request->pageNumber(),
            $request->pageSize(),
            $policy->manageAdministrators($request->user()),
        );

        return AvatarAssignmentResource::collection($page->appends($request->validated()));
    }

    public function assign(AssignAvatarRequest $request, int $user, AssignAvatar $assign): AvatarAssignmentResource
    {
        $asset = $request->safe()->nullableInteger('avatar_asset_id');

        return new AvatarAssignmentResource($assign($request->user(), $user, $asset));
    }

    public function audit(TablerAvatarCatalog $catalog): AvatarAuditResource
    {
        return new AvatarAuditResource($catalog->audit());
    }

    public function sync(SyncAvatarCatalogRequest $request, SyncTablerAvatars $sync): AvatarSyncResource
    {
        return new AvatarSyncResource($sync($request->safe()->boolean('dry_run')));
    }

    public function report(TablerAvatarCatalog $catalog): JsonResponse
    {
        return (new AvatarAuditResource($catalog->audit()))->response()
            ->header('Content-Disposition', 'attachment; filename="avatar-media-report.json"')
            ->header('Cache-Control', 'private, no-store');
    }
}
