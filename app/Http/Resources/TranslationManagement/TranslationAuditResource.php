<?php

namespace App\Http\Resources\TranslationManagement;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TranslationAuditResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'locale' => $this->resource['locale'],
            'counts' => $this->resource['counts'],
            'domains' => $this->resource['domains'],
            'registry_available' => $this->resource['registry_available'],
            'unreferenced_candidates' => $this->resource['unreferenced_candidates'],
            'publications' => array_map(static fn (array $publication): array => [
                'version' => $publication['version'],
                'published_at' => ApiDate::iso($publication['published_at']),
                'translated_keys' => $publication['translated_keys'],
            ], $this->resource['publications']),
        ];
    }
}
