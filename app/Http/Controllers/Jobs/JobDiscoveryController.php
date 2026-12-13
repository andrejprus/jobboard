<?php

namespace App\Http\Controllers\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Http\Requests\Jobs\DiscoveryDirectoryRequest;
use App\Http\Resources\Jobs\JobDiscoveryResource;
use App\Queries\Jobs\PublicJobDiscovery;

final class JobDiscoveryController
{
    public function __invoke(DiscoveryDirectoryRequest $request, PublicJobDiscovery $discovery, JobDiscoveryKind $kind, ?int $entry = null): JobDiscoveryResource
    {
        $context = $discovery->context($kind, $entry);

        return new JobDiscoveryResource($discovery->page($kind, $context, $request->pageNumber(), directory: $request->safe()->boolean('directory')));
    }
}
