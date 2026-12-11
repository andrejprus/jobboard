<?php

namespace App\Http\Resources\Settings;

use App\Support\Settings\PlatformUiSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'maintenance_banner' => $this->resource['maintenance_banner'],
            'public_header_order' => $this->resource['public_header_order'],
            'public_header_icons' => $this->resource['public_header_icons'],
            'public_header_hidden' => $this->resource['public_header_hidden'],
            'date_formats' => $this->resource['date_formats'],
            ...PlatformUiSettings::values($this->resource),
        ];
    }
}
