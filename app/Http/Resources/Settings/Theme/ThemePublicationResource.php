<?php

namespace App\Http\Resources\Settings\Theme;

use App\Http\Resources\Support\ApiDate;
use App\Support\Settings\Theme\ThemePalette;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ThemePublicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'published_at' => ApiDate::iso($this->resource->published_at),
            'restored_from_id' => $this->resource->restored_from_id,
            'typography' => ThemePalette::resolve($this->resource->tokens)->typography->values(),
        ];
    }
}
