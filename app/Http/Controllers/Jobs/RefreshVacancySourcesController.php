<?php

namespace App\Http\Controllers\Jobs;

use App\Actions\Jobs\RefreshVacancySources;
use App\Http\Resources\Jobs\VacancyRefreshResource;
use App\Services\Jobs\RefreshKey;
use App\Support\Identity\HostedPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RefreshVacancySourcesController
{
    public function __invoke(Request $request, RefreshVacancySources $refresh): JsonResponse
    {
        abort_unless(! app()->bound(HostedPreview::class) && (app()->runningUnitTests()
            || (app()->isProduction() && config('app.url') === RefreshKey::ORIGIN
                && $request->getSchemeAndHttpHost() === RefreshKey::ORIGIN)), 404);
        abort_unless(hash_equals(RefreshKey::token(), (string) $request->bearerToken()), 403);

        @set_time_limit(850);
        $result = $refresh->handle();
        $status = $result === null ? 409 : (in_array('failed', array_column($result, 'status'), true) ? 503 : 200);

        return (new VacancyRefreshResource($result ?? []))->response()->setStatusCode($status)
            ->header('Cache-Control', 'private, no-store');
    }
}
