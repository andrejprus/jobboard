<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OccupationMergeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'canonical_id' => $this->resource['canonical_id'] ?? null,
            'revision' => $this->resource['revision'],
            'blocked' => $this->resource['blocked'] ?? false,
            'targets' => $this->resource['targets']?->map(static fn (ReferenceEntry $entry) => [
                'id' => $entry->id, 'name' => ReferenceCatalog::label($entry, app()->getLocale()), 'code' => $entry->code,
            ]) ?? [],
        ];
    }
}
