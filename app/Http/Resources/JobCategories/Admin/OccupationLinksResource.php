<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OccupationLinksResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = $request->attributes->get('api_locale') ?? app()->getLocale();

        return [
            'revision' => $this->resource['revision'],
            'entries' => $this->resource['entries']->map(fn (ReferenceEntry $entry): array => [
                'id' => $entry->id,
                'kind' => $entry->kind,
                'name' => ReferenceCatalog::label($entry, $locale, config('app.fallback_locale')),
                'parent_name' => $entry->parent === null ? null : ReferenceCatalog::label($entry->parent, $locale, config('app.fallback_locale')),
                'active' => (bool) $entry->active,
            ])->all(),
        ];
    }
}
