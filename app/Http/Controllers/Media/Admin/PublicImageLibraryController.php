<?php

namespace App\Http\Controllers\Media\Admin;

use App\Actions\Media\ManagePublicImage;
use App\Http\Requests\Avatars\Admin\AvatarCatalogRequest;
use App\Http\Requests\Media\AssignPublicImageRequest;
use App\Http\Requests\Media\StorePublicImageRequest;
use App\Http\Requests\Media\UpdatePublicImageRequest;
use App\Http\Resources\Media\AdminImageResource;
use App\Models\Media\MediaAsset;
use App\Queries\Media\PublicImageQuery;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class PublicImageLibraryController
{
    public function index(AvatarCatalogRequest $request, PublicImageQuery $query): AnonymousResourceCollection
    {
        return AdminImageResource::collection($query->paginate($request->pageSize(), $request->pageNumber()));
    }

    public function store(StorePublicImageRequest $request, ManagePublicImage $action): AdminImageResource
    {
        return new AdminImageResource($action->upload($request->validated('image'), $request->validated('alt_text', []))->loadCount('attachments'));
    }

    public function assign(AssignPublicImageRequest $request, MediaAsset $asset, ManagePublicImage $action): AdminImageResource
    {
        return new AdminImageResource($action->assign($asset, $request->validated('kind'), $request->safe()->integer('target_id')));
    }

    public function update(UpdatePublicImageRequest $request, MediaAsset $asset, ManagePublicImage $action): AdminImageResource
    {
        return new AdminImageResource($action->updateMetadata($asset, $request->validated('name'),
            $request->validated('locale'), $request->validated('alt_text')));
    }

    public function destroy(MediaAsset $asset, ManagePublicImage $action): Response
    {
        $action->remove($asset);

        return response()->noContent();
    }
}
