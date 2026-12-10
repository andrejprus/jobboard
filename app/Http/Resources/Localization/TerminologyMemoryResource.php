<?php

namespace App\Http\Resources\Localization;

use App\Queries\TranslationManagement\TranslationMemoryQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @phpstan-import-type MemoryRow from TranslationMemoryQuery
 *
 * @property MemoryRow $resource
 */
final class TerminologyMemoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'domain' => $this->resource['domain'],
            'source_text' => $this->resource['source_text'],
            'target_text' => $this->resource['target_text'],
            'match' => $this->when(isset($this->resource['match']), fn () => $this->resource['match']),
            'score' => $this->when(isset($this->resource['score']), fn () => $this->resource['score']),
        ];
    }
}
