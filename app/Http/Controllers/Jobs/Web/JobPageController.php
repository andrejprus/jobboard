<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Http\Resources\Jobs\JobPageMetadata;
use App\Queries\Jobs\JobQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class JobPageController
{
    public function __invoke(string $slug, Request $request, JobQuery $jobs): View
    {
        $metadata = new JobPageMetadata($jobs->pageMetadata($slug));

        return view('app', $metadata->resolve($request));
    }
}
