<?php

namespace App\Http\Controllers\JobCategories\Admin;

use App\Actions\JobCategories\UpdateOccupationLinks;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Http\Requests\JobCategories\UpdateOccupationLinksRequest;
use App\Http\Resources\JobCategories\Admin\OccupationLinksResource;
use App\Queries\JobCategories\OccupationLinks;

final class OccupationLinksController
{
    public function show(OccupationLinks $links, int $profession, OccupationLinkKind $linkKind): OccupationLinksResource
    {
        return new OccupationLinksResource($links->read($links->profession($profession), $linkKind));
    }

    public function update(UpdateOccupationLinksRequest $request, UpdateOccupationLinks $update, int $profession, OccupationLinkKind $linkKind): OccupationLinksResource
    {
        $data = $request->validated();

        return new OccupationLinksResource($update->run($profession, $linkKind, $data['revision'], array_map(intval(...), $data['reference_ids'])));
    }
}
