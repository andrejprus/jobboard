<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PlatformQualityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'observed_at' => $this->resource['observed_at'],
            'datasets' => $this->resource['datasets'],
            'latest_report' => $this->resource['latest_report'],
        ];
    }
}
