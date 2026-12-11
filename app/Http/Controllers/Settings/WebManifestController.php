<?php

namespace App\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;

final class WebManifestController
{
    public function __invoke(): JsonResponse
    {
        $name = (string) config('app.name');

        $home = route('web.public.home', absolute: false);

        return response()->json([
            'id' => $home,
            'name' => $name,
            'short_name' => $name,
            'start_url' => $home,
            'scope' => $home,
            'display' => 'standalone',
            'background_color' => '#f8fafc',
            'theme_color' => '#2563eb',
            'icons' => [
                ['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, no-cache']);
    }
}
