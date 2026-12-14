<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\WriteReference;
use App\Http\Requests\JobCategories\OccupationRecommendationsRequest;
use App\Http\Requests\JobCategories\PublicReferenceFilters;
use App\Http\Requests\JobCategories\StoreReferenceRequest;
use App\Http\Requests\JobCategories\UpdateReferenceRequest;
use App\Http\Resources\JobCategories\Admin\ReferenceEntryResource;
use App\Http\Resources\JobCategories\Admin\ReferenceKindsResource;
use App\Http\Resources\JobCategories\OccupationRecommendationsResource;
use App\Http\Resources\JobCategories\PublicReferenceEntryResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Queries\JobCategories\OccupationRecommendations;
use App\Queries\JobCategories\ReferenceEntries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ReferenceController
{
    public function kinds(): ReferenceKindsResource
    {
        return new ReferenceKindsResource(null);
    }

    public function index(PublicReferenceFilters $request, ReferenceEntries $references, string $kind): AnonymousResourceCollection
    {
        return ReferenceEntryResource::collection(
            $references->paginate($kind, $request->pageSize(), $request->pageNumber(), includeInactive: true,
                parentId: $request->safe()->nullableInteger('parent_id'), search: $request->validated('q'),
                ids: $request->validated('ids') ?? [], locale: $request->validated('locale') ?? $request->attributes->get('api_locale'),
                codes: $request->validated('codes') ?? [], catalogOnly: $request->safe()->boolean('catalog'))
                ->appends($request->validated()),
        );
    }

    public function publicIndex(PublicReferenceFilters $request, ReferenceEntries $references, string $kind): CompactPageCollection
    {
        $data = $request->validated();
        $defaultLocale = $references->defaultLocale();
        $locale = $data['locale'] ?? $request->attributes->get('api_locale') ?? $defaultLocale;
        $entries = $references->paginate(
            $kind, $request->pageSize(), $request->pageNumber(), parentId: $request->safe()->nullableInteger('parent_id'), search: $data['q'] ?? null, ids: $data['ids'] ?? [],
            includeNarrower: $request->safe()->boolean('include_narrower'), locale: $locale, codes: $data['codes'] ?? [],
            catalogOnly: $request->safe()->boolean('catalog'), includePaths: $request->safe()->boolean('include_paths', $request->routeIs('taxonomy.professions.search')),
            categoryIds: $data['category_ids'] ?? [], subcategoryIds: $data['subcategory_ids'] ?? [],
            groupNames: $request->safe()->boolean('group_names'),
        );
        $entries->through(fn (object $entry) => new PublicReferenceEntryResource($entry, $locale, $defaultLocale));

        return new CompactPageCollection($entries, PublicReferenceEntryResource::class);
    }

    public function recommendations(OccupationRecommendationsRequest $request, ReferenceEntries $references, OccupationRecommendations $recommendations, int $profession): OccupationRecommendationsResource
    {
        $fallback = $references->defaultLocale();
        $locale = $request->validated('locale') ?? $request->attributes->get('api_locale') ?? $fallback;
        $specialization = $request->validated('specialization_id');

        return new OccupationRecommendationsResource(
            $recommendations->forProfession($profession, $specialization === null ? null : (int) $specialization, $locale), $locale, $fallback,
        );
    }

    public function store(StoreReferenceRequest $request, WriteReference $write, string $kind): JsonResponse
    {
        return (new ReferenceEntryResource($write->run($kind, null, $request->referenceData())))->response()->setStatusCode(201);
    }

    public function update(UpdateReferenceRequest $request, WriteReference $write, string $kind, int $entry): ReferenceEntryResource
    {
        return new ReferenceEntryResource($write->run($kind, $entry, $request->referenceData()));
    }
}
