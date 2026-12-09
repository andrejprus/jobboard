<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\WriteReference;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Http\Requests\JobCategories\PublicReferenceFilters;
use App\Http\Requests\JobCategories\StoreReferenceRequest;
use App\Http\Requests\JobCategories\UpdateReferenceRequest;
use App\Http\Resources\JobCategories\Admin\ReferenceEntryResource;
use App\Http\Resources\JobCategories\PublicReferenceEntryResource;
use App\Queries\JobCategories\ReferenceEntries;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ReferenceController
{
    public function kinds(): JsonResponse
    {
        return response()->json(['data' => ReferenceCatalog::KINDS]);
    }

    public function index(AdminPageRequest $request, ReferenceEntries $references, string $kind): AnonymousResourceCollection
    {
        return ReferenceEntryResource::collection(
            $references->paginate($kind, $request->pageSize(), $request->pageNumber(), includeInactive: true)
                ->appends($request->validated()),
        );
    }

    public function publicIndex(PublicReferenceFilters $request, ReferenceEntries $references, string $kind): JsonResponse
    {
        $data = $request->validated();
        $locale = $data['locale'] ?? $references->defaultLocale();
        $entries = $references->paginate(
            $kind, $request->pageSize(), $request->pageNumber(), parentId: $request->safe()->nullableInteger('parent_id'),
        );
        $entries->through(fn (object $entry) => (new PublicReferenceEntryResource($entry, $locale))->resolve($request));

        return response()->json(['data' => $entries->items(), 'meta' => [
            'current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total(),
        ]]);
    }

    public function store(StoreReferenceRequest $request, WriteReference $write, string $kind): JsonResponse
    {
        return (new ReferenceEntryResource($write->run($kind, null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(UpdateReferenceRequest $request, WriteReference $write, string $kind, int $entry): ReferenceEntryResource
    {
        return new ReferenceEntryResource($write->run($kind, $entry, $request->validated()));
    }
}
