<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Queries\Jobs\JobQuery;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\Response;

final class JobSitemapController
{
    public function robots(): Response
    {
        $sitemap = route('web.sitemap.index');

        return response("User-agent: *\nDisallow:\nSitemap: $sitemap\n", headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function index(JobQuery $jobs): Response
    {
        $urls = [route('web.sitemap.pages')];
        foreach ($jobs->sitemapShards() as $firstId) {
            $urls[] = route('web.sitemap.jobs', ['firstId' => $firstId]);
        }

        return response()->view('seo.sitemap-index', ['urls' => $urls], headers: ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function pages(PublicJobDiscovery $discovery, ManagedLanguage $languages): Response
    {
        $urls = [url('/'), url('/jobs'), url('/companies'), url('/about'), url('/faq'), url('/contact')];
        $locales = $languages->activeLanguages()->pluck('code');
        foreach ([JobDiscoveryKind::Categories, JobDiscoveryKind::Countries] as $kind) {
            if ($discovery->hasContent($kind, $discovery->context($kind, null))) {
                $name = $kind->belongsToGeography() ? 'web.discovery.geography' : 'web.discovery.taxonomy';
                foreach ($locales as $locale) {
                    $urls[] = route($name, ['lang' => $locale]);
                }
            }
        }

        return $this->urlset($urls);
    }

    public function jobs(JobQuery $jobs, int $firstId): Response
    {
        $slugs = $jobs->sitemapSlugs($firstId);
        abort_if($slugs === [], 404);

        return $this->urlset(array_map(fn (string $slug) => route('web.jobs.show', ['slug' => $slug]), $slugs));
    }

    /** @param list<string> $urls */
    private function urlset(array $urls): Response
    {
        return response()->view('seo.sitemap', ['urls' => $urls], headers: ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
