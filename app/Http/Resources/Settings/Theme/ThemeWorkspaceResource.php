<?php

namespace App\Http\Resources\Settings\Theme;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ThemeWorkspaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'revision' => $data['revision'],
            'tokens' => $data['palette']->tokens(),
            'typography' => $data['palette']->typography->values(),
            'publication' => $data['publication'] === null ? null : new ThemePublicationResource($data['publication']),
            'history' => ThemePublicationResource::collection($data['history']),
            'history_page' => $data['history_page'],
            'history_has_next' => $data['history_has_next'],
        ];
    }
}
