<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class WebManifestResource extends JsonResource
{
    /** Browsers read the manifest members at the top level. */
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['home'],
            'name' => $this->resource['name'],
            'short_name' => $this->resource['name'],
            'start_url' => $this->resource['home'],
            'scope' => $this->resource['home'],
            'display' => 'standalone',
            'background_color' => '#f8fafc',
            'theme_color' => '#2563eb',
            'icons' => [
                ['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];
    }
}
