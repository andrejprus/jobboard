<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Http\Requests\Support\PublicPageRequest;
use App\Queries\Jobs\JobQuery;
use App\Queries\Jobs\PublicHomeQuery;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class PublicJobsPageController
{
    public function home(PublicHomeQuery $home, PublicPage $seo): Response
    {
        $content = $home->read(app()->getLocale(), indexableOnly: true);
        $title = __('seo.pages.home_title');
        $description = __('seo.pages.home_description');

        return PublicPage::render([
            ...$seo->metadata(route('web.public.home', absolute: false), $title, $description, type: 'home', variables: [
                'jobs_count' => $content['total_jobs'], 'company_count' => $content['total_hiring_companies'],
            ]),
            'publicEntry' => 'resources/js/modules/public/pages/HomeView.vue',
            'publicRoute' => 'home',
            'publicContent' => ['title' => $title, 'intro' => $description, 'jobs' => $content['latest_jobs'],
                'companies' => $content['companies'], 'categories' => $content['categories']],
        ]);
    }

    public function index(PublicPageRequest $request, JobQuery $jobs, PublicPage $seo): Response
    {
        $variant = $request->isSearchVariant();
        $page = $variant ? null : $jobs->publicSummaryPage($request->pageNumber());
        if (! $request->isValidPage($page?->lastPage() ?? $request->pageNumber())) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $title = __('seo.pages.jobs_title');
        $description = __('seo.pages.jobs_description');

        return PublicPage::render([
            ...$seo->metadata(route('web.public.jobs', absolute: false), $title, $description, ! $variant, page: $request->pageNumber(), type: 'jobs',
                variables: ['jobs_count' => $page?->total()]),
            'publicEntry' => 'resources/js/modules/jobs/pages/JobIndex.vue',
            'publicRoute' => 'jobs',
            'publicContent' => ['title' => $title, 'intro' => $description, 'jobs' => $page?->items() ?? [],
                'pagination' => $page, 'path' => route('web.public.jobs', absolute: false)],
        ]);
    }
}
