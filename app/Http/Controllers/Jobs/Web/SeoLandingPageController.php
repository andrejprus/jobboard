<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Http\Requests\Support\PublicPageRequest;
use App\Queries\Seo\PublishedLandingMetrics;
use App\Services\Seo\SeoConfiguration;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class SeoLandingPageController
{
    public function __invoke(
        PublicPageRequest $request,
        string $slug,
        SeoConfiguration $configuration,
        PublishedLandingMetrics $metrics,
        PublicPage $seo,
    ): Response {
        $locale = app()->getLocale();
        $landing = $configuration->publishedLanding($slug, $locale);
        if ($landing === null || ! $request->isValidPage(1)) {
            return PublicPage::render(['noIndex' => true], 404);
        }

        $path = route('web.public.landing', ['slug' => $slug], absolute: false);
        $insights = $metrics->read($landing->search_path, $locale);
        $listings = $insights->jobs;
        $availableLocales = $configuration->indexableLandings()
            ->where('slug', $slug)
            ->filter(fn ($translation): bool => $translation->search_path === $landing->search_path)
            ->pluck('locale')->all();
        $breadcrumbs = [
            ['title' => __('seo.pages.home_link'), 'url' => $seo->localizedUrl(route('web.public.home', absolute: false), $locale)],
            ['title' => __('seo.pages.jobs_title'), 'icon' => 'jobs', 'url' => $seo->localizedUrl(route('web.public.jobs', absolute: false), $locale)],
            ['title' => $landing->title, 'icon' => 'search', 'url' => $seo->localizedUrl($path, $locale)],
        ];
        $indexable = $landing->indexable && $listings->isNotEmpty() && ! $request->isSearchVariant();
        $list = $listings->values()->map(fn ($job, int $index): array => [
            '@type' => 'ListItem', 'position' => $index + 1, 'name' => $job->title, 'url' => PublicPage::absoluteUrl(route('web.jobs.show', ['slug' => $job->slug], absolute: false)),
        ])->all();

        return PublicPage::render([
            ...$seo->metadata($path, $landing->title, $landing->summary, $indexable, type: 'landing', breadcrumbs: $breadcrumbs,
                variables: ['jobs_count' => $insights->activeCount],
                schema: $list === [] ? [] : ['@type' => 'ItemList', 'itemListElement' => $list], locales: $availableLocales),
            'staticPublicPage' => true,
            'publicContent' => ['title' => $landing->title, 'intro' => $landing->summary, 'body' => $landing->body,
                'searchPath' => $insights->searchPath, 'jobs' => $listings, 'breadcrumbs' => $breadcrumbs, 'landingInsights' => $insights],
        ]);
    }
}
