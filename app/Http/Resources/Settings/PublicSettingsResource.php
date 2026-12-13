<?php

namespace App\Http\Resources\Settings;

use App\Support\Settings\PlatformUiSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return PlatformUiSettings::publicValues($this->resource);
    }
}
