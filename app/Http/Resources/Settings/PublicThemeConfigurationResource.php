<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicThemeConfigurationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['tokens' => $this->resource->tokens(), 'typography' => $this->resource->typography->values()];
    }
}
