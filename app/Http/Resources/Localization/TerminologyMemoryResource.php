<?php

namespace App\Http\Resources\Localization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property array{key: string, domain: string, source_text: string, target_text: string} $resource */
final class TerminologyMemoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'domain' => $this->resource['domain'],
            'source_text' => $this->resource['source_text'],
            'target_text' => $this->resource['target_text'],
        ];
    }
}
