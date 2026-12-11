<?php

namespace App\Http\Controllers\Settings;

use App\Http\Resources\Settings\PublicThemeConfigurationResource;
use App\Queries\Settings\Theme\ReadPublishedTheme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicThemeConfigurationController
{
    public function __invoke(Request $request, ReadPublishedTheme $theme): JsonResponse
    {
        $palette = $theme->handle();
        $response = (new PublicThemeConfigurationResource($palette))->response($request);
        $response->headers->set('Cache-Control', 'public, no-cache');
        $response->setEtag(hash('sha256', json_encode($palette->storage(), JSON_THROW_ON_ERROR)));
        $response->isNotModified($request);

        return $response;
    }
}
