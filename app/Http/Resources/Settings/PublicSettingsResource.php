<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'maintenance_banner' => $this->resource,
        ];
    }
}
