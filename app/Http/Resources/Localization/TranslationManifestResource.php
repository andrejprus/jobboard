<?php

namespace App\Http\Resources\Localization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TranslationManifestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'locale' => $this->resource['locale'],
            'version' => $this->resource['version'],
            'groups' => $this->resource['groups'],
        ];
    }
}
