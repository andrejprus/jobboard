<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Services\Seo\SitemapService;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class JobSitemapController
{
    public function robots(): Response
    {
        if (config('app.private_site')) {
            return response("User-agent: *\nDisallow: /\n", headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $sitemap = PublicPage::absoluteUrl(route('web.sitemap.index', absolute: false));

        return response(
            "User-agent: *\nDisallow: /api/v1/admin/\nDisallow: /api/v1/candidate/\nDisallow: /api/v1/employer/\nSitemap: $sitemap\n",
            headers: ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }

    public function index(SitemapService $sitemap): Response
    {
        abort_if(config('app.private_site', false), 404);
        $urls = $sitemap->index();
        abort_if(count($urls) > SitemapService::MAX_URLS, 503);

        return $this->xml('sitemap-index', ['urls' => $urls]);
    }

    public function pages(SitemapService $sitemap): Response
    {
        abort_if(config('app.private_site', false), 404);

        return $this->urlset($sitemap->legacyPages());
    }

    public function section(SitemapService $sitemap, string $section): Response
    {
        abort_if(config('app.private_site', false), 404);

        return $this->urlset($sitemap->section($section));
    }

    public function sectionShard(SitemapService $sitemap, string $section, int $firstEntry): Response
    {
        abort_if(config('app.private_site', false), 404);

        return $this->urlset($sitemap->section($section, $firstEntry));
    }

    public function companies(SitemapService $sitemap, int $firstId): Response
    {
        abort_if(config('app.private_site', false), 404);

        return $this->urlset($sitemap->companyEntries($firstId));
    }

    public function jobs(SitemapService $sitemap, int $firstId): Response
    {
        abort_if(config('app.private_site', false), 404);

        return $this->urlset($sitemap->jobEntries($firstId));
    }

    private function urlset(array $entries): Response
    {
        abort_if($entries === [], 404);
        abort_if(count($entries) > SitemapService::MAX_URLS, 503);

        return $this->xml('sitemap', ['entries' => $entries]);
    }

    private function xml(string $view, array $data): Response
    {
        $response = response()->view('seo.'.$view, $data, headers: [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
        abort_if(strlen($response->getContent()) > SitemapService::MAX_BYTES, 503);

        return $response;
    }
}
