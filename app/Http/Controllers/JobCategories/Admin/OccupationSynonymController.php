<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\WriteOccupationSynonym;
use App\Http\Requests\JobCategories\OccupationSynonymRequest;
use App\Http\Resources\JobCategories\Admin\OccupationSynonymResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Queries\JobCategories\OccupationSynonyms;

final class OccupationSynonymController
{
    public function index(OccupationSynonymRequest $request, OccupationSynonyms $aliases, int $entry): CompactPageCollection
    {
        $page = $aliases->page($entry, $request->validated('locale'), $request->pageSize(), $request->pageNumber());

        return new CompactPageCollection($page, OccupationSynonymResource::class);
    }

    public function save(OccupationSynonymRequest $request, WriteOccupationSynonym $write, int $entry, ?int $synonym = null): OccupationSynonymResource
    {
        return new OccupationSynonymResource($write->execute($entry, $synonym, $request->validated()));
    }
}
