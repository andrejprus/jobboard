<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\WriteReference;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Http\Requests\JobCategories\PublicReferenceFilters;
use App\Http\Requests\JobCategories\StoreReferenceRequest;
use App\Http\Requests\JobCategories\UpdateReferenceRequest;
use App\Http\Resources\JobCategories\Admin\ReferenceEntryResource;
use App\Http\Resources\JobCategories\Admin\ReferenceKindsResource;
use App\Http\Resources\JobCategories\PublicReferenceEntryResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Queries\JobCategories\ReferenceEntries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ReferenceController
{
    public function kinds(): ReferenceKindsResource
    {
        return new ReferenceKindsResource(null);
    }

    public function index(AdminPageRequest $request, ReferenceEntries $references, string $kind): AnonymousResourceCollection
    {
        return ReferenceEntryResource::collection(
            $references->paginate($kind, $request->pageSize(), $request->pageNumber(), includeInactive: true)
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
        );
        $entries->through(fn (object $entry) => new PublicReferenceEntryResource($entry, $locale, $defaultLocale));

        return new CompactPageCollection($entries, PublicReferenceEntryResource::class);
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
