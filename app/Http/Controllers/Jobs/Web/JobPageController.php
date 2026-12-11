<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Http\Resources\Jobs\JobPageMetadata;
use App\Queries\Jobs\JobQuery;
use App\Support\PublicPage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class JobPageController
{
    public function __invoke(string $slug, Request $request, JobQuery $jobs): Response
    {
        $job = $jobs->pageMetadata($slug);
        $metadata = new JobPageMetadata($job);

        $page = $metadata->resolve($request);
        if ($job !== null) {
            $page['publicContent']['relatedJobs'] = $jobs->relatedSeoJobs($job);
            $page['publicContent']['links'] = $jobs->relatedSeoDirectories($job, app()->getLocale());
        }

        return PublicPage::render($page, $job === null ? 404 : 200);
    }
}
