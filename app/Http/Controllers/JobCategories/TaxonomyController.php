<?php

namespace App\Http\Controllers\JobCategories;

use App\Http\Requests\JobCategories\TaxonomyRequest;
use App\Http\Resources\JobCategories\OccupationPathResource;
use App\Http\Resources\JobCategories\PublicReferenceEntryResource;
use App\Http\Resources\JobCategories\TaxonomyEntryResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\OccupationPaths;
use App\Queries\JobCategories\PublicTaxonomy;
use App\Queries\JobCategories\ReferenceEntries;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class TaxonomyController
{
    public function __construct(private PublicTaxonomy $taxonomy, private ReferenceEntries $references) {}

    public function category(TaxonomyRequest $request, int $category): TaxonomyEntryResource
    {
        $fallback = $this->references->defaultLocale();

        return new TaxonomyEntryResource($this->taxonomy->category($category), $request->language($fallback), $fallback);
    }

    public function children(TaxonomyRequest $request, int $category, string $kind): CompactPageCollection
    {
        $subcategory = $kind === 'professions' ? $request->safe()->nullableInteger('subcategory_id') : null;

        return $this->listing($request, $kind, $this->taxonomy->branch($category, $subcategory));
    }

    public function profession(TaxonomyRequest $request, int $profession): TaxonomyEntryResource
    {
        $fallback = $this->references->defaultLocale();
        $locale = $request->language($fallback);

        return new TaxonomyEntryResource($this->taxonomy->profession($profession, $locale), $locale, $fallback);
    }

    public function specializations(TaxonomyRequest $request, int $profession): CompactPageCollection
    {
        $this->taxonomy->requireProfession($profession);

        return $this->listing($request, 'positions', $profession);
    }

    public function paths(TaxonomyRequest $request, int $profession): CompactPageCollection
    {
        $locale = $request->language($this->references->defaultLocale());
        $paths = OccupationPaths::for($this->taxonomy->profession($profession, $locale), $locale);
        $size = $request->pageSize();
        $page = $request->pageNumber();

        return new CompactPageCollection(new LengthAwarePaginator(array_slice($paths, ($page - 1) * $size, $size), count($paths), $size, $page), OccupationPathResource::class);
    }

    public function related(TaxonomyRequest $request, int $profession, string $group): CompactPageCollection
    {
        $fallback = $this->references->defaultLocale();
        $locale = $request->language($fallback);
        $entries = $this->taxonomy->related($profession, $group, $locale, $request->pageSize(), $request->pageNumber(),
            $request->safe()->nullableInteger('specialization_id'), $request->validated('q'));
        $entries->through(fn (ReferenceEntry $entry) => new TaxonomyEntryResource($entry, $locale, $fallback));

        return new CompactPageCollection($entries, TaxonomyEntryResource::class);
    }

    private function listing(TaxonomyRequest $request, string $kind, int $parent): CompactPageCollection
    {
        $fallback = $this->references->defaultLocale();
        $locale = $request->language($fallback);
        $entries = $this->references->paginate($kind, $request->pageSize(), $request->pageNumber(), parentId: $parent,
            search: $request->validated('q'), ids: $request->validated('ids') ?? [], includeNarrower: true,
            locale: $locale, codes: $request->validated('codes') ?? [], includePaths: true);
        $entries->through(fn (object $entry) => new PublicReferenceEntryResource($entry, $locale, $fallback));

        return new CompactPageCollection($entries, PublicReferenceEntryResource::class);
    }
}
