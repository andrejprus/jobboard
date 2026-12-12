<?php

namespace App\Http\Controllers\Settings;

use App\Http\Resources\Settings\WebManifestResource;
use Illuminate\Http\JsonResponse;

final class WebManifestController
{
    public function __invoke(): JsonResponse
    {
        $manifest = new WebManifestResource([
            'name' => (string) config('app.name'),
            'home' => route('web.public.home', absolute: false),
        ]);

        return $manifest->response()->withHeaders(['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, no-cache']);
    }
}
