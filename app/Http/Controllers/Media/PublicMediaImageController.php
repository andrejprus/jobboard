<?php

namespace App\Http\Controllers\Media;

use App\Http\Requests\Media\ImageVariantRequest;
use App\Http\Responses\ImageVariant;
use App\Queries\Media\PublicImageQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PublicMediaImageController
{
    public function __invoke(ImageVariantRequest $request, string $fingerprint, PublicImageQuery $query): StreamedResponse
    {
        $image = $query->findByFingerprint($fingerprint);
        abort_unless($image->mime === 'image/webp' && (
            $image->path === 'studio-media/'.$fingerprint.'.webp'
            || preg_match('/\Alibrary-images\/[a-f0-9-]{36}\.webp\z/', $image->path) === 1
        ), 404);
        $width = $request->safe()->integer('w') ?: null;

        return ImageVariant::publicFile($image->path, $image->mime, $image->width, $width);
    }
}
