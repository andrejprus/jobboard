<?php

namespace App\Http\Resources\Settings;

use App\Support\Settings\PlatformUiSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PlatformSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'registration_enabled' => $this->resource['registration_enabled'],
            'maintenance_banner' => $this->resource['maintenance_banner'],
            'max_active_jobs_per_employer' => $this->resource['max_active_jobs_per_employer'],
            ...PlatformUiSettings::values($this->resource),
        ];
    }
}
