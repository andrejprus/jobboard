<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\ImportProfessionalTaxonomy;
use App\Http\Requests\JobCategories\TaxonomyExchangeRequest;
use App\Http\Requests\JobCategories\TaxonomyTreeRequest;
use App\Http\Resources\JobCategories\Admin\TaxonomyContextResource;
use App\Http\Resources\JobCategories\Admin\TaxonomyExportResource;
use App\Http\Resources\JobCategories\Admin\TaxonomyNodeResource;
use App\Http\Resources\JobCategories\Admin\TaxonomyQualityResource;
use App\Http\Resources\JobCategories\Admin\TaxonomyReleaseResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Models\JobCategories\ReferenceEntry;
use App\Queries\JobCategories\TaxonomyExchange;
use App\Queries\JobCategories\TaxonomyQuality;
use App\Queries\JobCategories\TaxonomyTree;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class TaxonomyController
{
    public function __construct(private TaxonomyQuality $quality) {}

    public function quality(): TaxonomyQualityResource
    {
        return new TaxonomyQualityResource($this->quality->summary());
    }

    public function tree(TaxonomyTreeRequest $request, TaxonomyTree $tree): CompactPageCollection
    {
        $locales = $this->quality->locales();
        $locale = $request->validated('locale') ?? $request->attributes->get('api_locale') ?? app()->getLocale();
        $result = $tree->page($request->safe()->nullableInteger('parent_id'), $request->validated('q'),
            $request->validated('issue'), $locale, $locales, $request->pageSize(), $request->pageNumber());
        $result->through(static fn (ReferenceEntry $entry) => new TaxonomyNodeResource($entry, $locale, $locales));

        return new CompactPageCollection($result, TaxonomyNodeResource::class);
    }

    public function context(TaxonomyExchange $exchange, int $entry): TaxonomyContextResource
    {
        return new TaxonomyContextResource($exchange->context($entry), $this->quality->locales());
    }

    public function release(TaxonomyExchange $exchange): TaxonomyReleaseResource
    {
        return new TaxonomyReleaseResource($exchange->preview());
    }

    public function import(TaxonomyExchangeRequest $request, ImportProfessionalTaxonomy $import): TaxonomyReleaseResource
    {
        return new TaxonomyReleaseResource($import->handle($request->validated('checksum'), $request->validated('editorial_checksum')));
    }

    public function export(TaxonomyExchangeRequest $request, TaxonomyExchange $exchange): StreamedResponse
    {
        $entries = $exchange->export($request->validated('kind'));

        return response()->streamDownload(static function () use ($entries, $request): void {
            foreach ($entries as $entry) {
                echo json_encode((new TaxonomyExportResource($entry))->resolve($request),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
            }
        }, 'jobboard-taxonomy.ndjson', ['Content-Type' => 'application/x-ndjson', 'Cache-Control' => 'private, no-store']);
    }
}
