<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ReferenceEntry */
final class TaxonomyNodeResource extends JsonResource
{
    /** @param list<string> $locales */
    public function __construct(ReferenceEntry $entry, private readonly string $locale, private readonly array $locales)
    {
        parent::__construct($entry);
    }

    public function toArray(Request $request): array
    {
        $labels = json_decode($this->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $missing = array_values(array_filter($this->locales, static fn (string $language) => blank($labels[$language] ?? null)));
        $descriptions = json_decode($this->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $missingDescriptions = array_values(array_filter($this->locales, static fn (string $language) => blank($descriptions[$language] ?? null)));
        $ancestors = [];
        $node = $this->resource;
        while ($node->relationLoaded('parent') && ($node = $node->getRelation('parent')) !== null) {
            $ancestors[] = $this->summary($node);
        }
        $professions = ($this->professions_count ?? 0) + ($this->secondary_count ?? 0);
        $branches = $this->branches_count ?? 0;
        $specializations = ($this->specializations_count ?? 0) + ($this->narrower_count ?? 0);

        return [
            ...$this->summary($this->resource),
            'code' => $this->code,
            'icon' => ReferenceCatalog::icon($this->resource, $this->kind),
            'active' => (bool) $this->active,
            'ancestors' => array_reverse($ancestors),
            'branches_count' => $branches,
            'professions_count' => $professions,
            'specializations_count' => $specializations,
            'children_count' => $branches + $professions + $specializations,
            'jobs_count' => $this->jobs_count ?? 0,
            'missing_locales' => $missing,
            'missing_description_locales' => $missingDescriptions,
            'description_coverage' => $this->locales ? (int) floor(100 * (count($this->locales) - count($missingDescriptions)) / count($this->locales)) : 0,
            'coverage' => $this->locales ? (int) floor(100 * (count($this->locales) - count($missing)) / count($this->locales)) : 0,
        ];
    }

    /** @return array{registry_id:int,id:int,kind:string,name:string} */
    private function summary(ReferenceEntry $entry): array
    {
        return [
            'registry_id' => $entry->id, 'id' => $entry->native_id ?? $entry->id, 'kind' => $entry->kind,
            'name' => ReferenceCatalog::label($entry, $this->locale),
        ];
    }
}
