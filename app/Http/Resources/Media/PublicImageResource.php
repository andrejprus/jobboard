<?php

namespace App\Http\Resources\Media;

use App\Models\Media\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MediaAsset */
final class PublicImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $url = route('audience.public.media.image', ['fingerprint' => $this->sha256], false);
        $alt = $this->alt_text ?? [];

        return [
            'url' => $url,
            'width' => $this->width,
            'height' => $this->height,
            'alt' => $alt[app()->getLocale()] ?? $alt[config('app.fallback_locale')] ?? '',
            'synthetic' => $this->synthetic,
            ...($this->license_url !== null ? ['credit' => [
                'name' => $this->attribution, 'source_url' => $this->source_url, 'license' => $this->license, 'license_url' => $this->license_url,
            ]] : []),
        ];
    }
}
