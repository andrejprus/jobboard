<?php

namespace App\Http\Controllers\Avatars;

use App\Http\Requests\Media\ImageVariantRequest;
use App\Http\Responses\AvatarImage;
use App\Queries\Avatars\VisibleAvatar;
use App\Queries\CandidateProfiles\ProfileAssetQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AvatarController
{
    public function self(ImageVariantRequest $request, ProfileAssetQuery $assets): StreamedResponse
    {
        return AvatarImage::forProfile($assets->avatar($request->user()->id), $request->safe()->nullableInteger('w'));
    }

    public function show(ImageVariantRequest $request, int $user, VisibleAvatar $avatars): StreamedResponse
    {
        return AvatarImage::respond($avatars->forContact($request->user(), $user), $request->safe()->nullableInteger('w'));
    }
}
