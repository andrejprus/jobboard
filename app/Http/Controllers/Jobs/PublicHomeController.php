<?php

namespace App\Http\Controllers\Jobs;

use App\Http\Resources\Jobs\PublicHomeResource;
use App\Queries\Jobs\PublicHomeQuery;

final class PublicHomeController
{
    public function __invoke(PublicHomeQuery $home): PublicHomeResource
    {
        return new PublicHomeResource($home->read(app()->getLocale(), indexableOnly: true));
    }
}
