<?php

namespace App\Http\Controllers\Settings\Admin;

use App\Http\Resources\Settings\PlatformQualityResource;
use App\Queries\Settings\Quality\PlatformQualityOverview;
use Illuminate\Http\JsonResponse;

final class PlatformQualityController
{
    public function __invoke(PlatformQualityOverview $overview): JsonResponse
    {
        return (new PlatformQualityResource($overview->read()))->response()
            ->header('Cache-Control', 'private, no-store');
    }
}
