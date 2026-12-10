<?php

namespace App\Http\Resources\TranslationManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TranslationExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'locale' => $this->resource['locale'],
            'version' => $this->resource['version'],
            'entries' => (object) $this->resource['entries'],
        ];
    }
}
