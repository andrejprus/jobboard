<?php

namespace App\Services\Seo;

use App\Actions\Seo\SuggestPublicLandings;
use App\Enums\Jobs\JobStatus;
use App\Models\Jobs\JobListing;
use App\Models\Seo\SeoRedirect;
use App\Models\Seo\SeoTemplate;
use App\Services\Jobs\Seo\JobSeoEligibility;
use App\Services\Localization\ManagedLanguage;
use App\Support\PageAddress;
use App\Support\PublicPage;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

final class SeoAuditService
{
    /** @var array<string, Response> */
    private array $responses = [];

    public function __construct(
        private readonly Kernel $kernel,
        private readonly ManagedLanguage $languages,
        private readonly JobSeoEligibility $eligibility,
        private readonly SeoAuditReportStore $reports,
        private readonly SuggestPublicLandings $landings,
    ) {}

    public function audit(int $limit = 100, bool $store = false): array
    {
        $this->responses = [];
        $started = now();
        [$maps, $urls, $findings] = $this->sitemaps();
        $documents = 0;
        $indexable = 0;
        $jobPostings = 0;
        $links = [];
        $fingerprints = [];
        $alternateTargets = [];
        $unchecked = count($urls);

        foreach (array_slice($urls, 0, $limit) as $url) {
            $unchecked--;
            $response = $this->request($url);
            if ($response->getStatusCode() !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                $findings[] = $this->issue('http', $url, ['status' => $response->getStatusCode()]);

                continue;
            }
            $documents++;
            $document = $this->html($response);
            $indexable += ! $this->isNoindex($response, $document);
            $title = $this->text($document, '//head/title');
            $description = $this->text($document, '//head/meta[@name="description"]/@content');
            if ($title === '') {
                $findings[] = $this->issue('missing_title', $url);
            }
            if ($description === '') {
                $findings[] = $this->issue('missing_description', $url);
            }
            $key = $title."\n".$description;
            $contentLanguage = (string) $response->headers->get('Content-Language');
            $fingerprint = hash('sha256', $contentLanguage."\n".$key);
            $prior = $fingerprints[$fingerprint] ?? null;
            if ($prior !== null && $this->pathOnly($prior) !== $this->pathOnly($url)) {
                $findings[] = $this->issue('duplicate_metadata', $url, ['other' => $this->relative($prior)]);
            }
            $fingerprints[$fingerprint] = $url;
            if ($this->text($document, '//*[@id="public-page-content"]//h1') === '') {
                $findings[] = $this->issue('html', $url);
            }
            $canonicals = $document->query('//head/link[@rel="canonical"]/@href');
            if ($canonicals->length !== 1 || $canonicals->item(0)->nodeValue !== $url || $this->isNoindex($response, $document)) {
                $findings[] = $this->issue('canonical', $url, ['count' => $canonicals->length]);
            }
            if ($this->text($document, '//head/meta[@property="og:title"]/@content') === ''
                || $this->text($document, '//head/meta[@property="og:image"]/@content') === '') {
                $findings[] = $this->issue('open_graph', $url);
            }
            foreach ($document->query('//*[@id="public-page-content"]//img[not(@alt)]') as $image) {
                $findings[] = $this->issue('alt', $url);
            }
            $seenAlternates = [];
            foreach ($document->query('//head/link[@rel="alternate"][@hreflang]') as $alternate) {
                if (! $alternate instanceof DOMElement) {
                    continue;
                }
                $locale = $alternate->getAttribute('hreflang');
                $href = $alternate->getAttribute('href');
                if (isset($seenAlternates[$locale]) || ! $this->isLocal($href)) {
                    $findings[] = $this->issue('hreflang', $url, ['locale' => $locale]);

                    continue;
                }
                $seenAlternates[$locale] = $href;
                if ($locale !== 'x-default') {
                    $alternateTargets[$url][$locale] = $href;
                }
            }
            if ($seenAlternates !== [] && ($seenAlternates[$contentLanguage] ?? null) !== $url) {
                $findings[] = $this->issue('hreflang', $url, ['locale' => $contentLanguage]);
            }
            $jobSchemas = [];
            foreach ($document->query('//head/script[@type="application/ld+json"]') as $script) {
                $schema = json_decode($script->textContent, true);
                if (! is_array($schema) || ($schema['@context'] ?? null) !== 'https://schema.org') {
                    $findings[] = $this->issue('structured_data', $url);

                    continue;
                }
                if (($schema['@type'] ?? null) === 'JobPosting') {
                    $jobSchemas[] = $schema;
                }
            }
            if ($jobSchemas !== []) {
                if (count($jobSchemas) !== 1 || ! $this->validJobSchema($jobSchemas[0], $url) || $this->isNoindex($response, $document)) {
                    $findings[] = $this->issue('job_posting', $url);
                } else {
                    $jobPostings++;
                }
            }
            foreach ($document->query('//*[@id="public-page-content"]//a[@href]') as $anchor) {
                if (! $anchor instanceof DOMElement) {
                    continue;
                }
                $href = $this->localLink($anchor);
                if ($href !== null) {
                    $links[$href] ??= $url;
                }
            }
        }

        $active = $this->languages->activeLanguages()->pluck('code')->all();
        foreach ($alternateTargets as $source => $alternates) {
            foreach ($alternates as $locale => $target) {
                if (! in_array($locale, $active, true) || ! $this->isLocal($target)) {
                    $findings[] = $this->issue('hreflang', $source, ['locale' => $locale]);

                    continue;
                }
                if ($this->request($target)->getStatusCode() !== 200
                    || $this->request($target)->headers->get('Content-Language') !== $locale) {
                    $findings[] = $this->issue('hreflang', $source, ['locale' => $locale]);

                    continue;
                }
                $expected = $this->request($source)->headers->get('Content-Language');
                $alternateDocument = $this->html($this->request($target));
                $reciprocal = $alternateDocument->query('//head/link[@rel="alternate"][@hreflang="'.$expected.'"]/@href');
                if ($reciprocal->length !== 1 || $reciprocal->item(0)->nodeValue !== $source
                    || $this->text($alternateDocument, '//head/link[@rel="canonical"]/@href') !== $target) {
                    $findings[] = $this->issue('hreflang', $source, ['locale' => $locale]);
                }
            }
        }
        $sampledLinks = array_slice($links, 0, $limit, preserve_keys: true);
        foreach ($sampledLinks as $link => $source) {
            if ($this->brokenLink($link)) {
                $findings[] = $this->issue('broken_link', $source, ['target' => $this->relative($link)]);
            }
        }
        foreach ($this->landings->emptyPublished() as $empty) {
            $findings[] = $this->issue('empty_landing', PublicPage::absoluteUrl(route('web.public.landing', ['slug' => $empty['slug']], absolute: false)), ['locale' => $empty['locale']]);
        }
        array_push($findings, ...$this->expiredFindings($urls, $limit));
        if (Schema::hasTable((new SeoRedirect)->getTable())) {
            foreach (SeoRedirect::query()->where('enabled', true)->lazyById(100) as $redirect) {
                $source = PublicPage::absoluteUrl($redirect->source_path);
                $target = PublicPage::absoluteUrl($redirect->target_path);
                if ($this->request($source)->getStatusCode() !== $redirect->status || $this->request($target)->getStatusCode() !== 200) {
                    $findings[] = $this->issue('redirect', $source, ['target' => $redirect->target_path]);
                }
            }
        }
        $templateCount = Schema::hasTable((new SeoTemplate)->getTable()) ? SeoTemplate::query()->count() : 0;
        $findings = array_values(array_unique($findings, SORT_REGULAR));
        $metrics = [
            'sitemaps' => count($maps),
            'sitemap_urls' => count($urls),
            'http_documents' => $documents,
            'indexable_documents' => $indexable,
            'job_postings' => $jobPostings,
            ...$this->activeVacancies(),
            'landing_urls' => count(array_filter($urls, fn (string $url): bool => str_starts_with($this->pathOnly($url), '/landing/'))),
            'templates' => $templateCount,
            'active_languages' => count($active),
            'uninspected_sitemap_urls' => $unchecked,
            'checked_internal_links' => count($sampledLinks),
        ];
        if ($store) {
            $this->reports->store($started, $metrics, $findings);
        }

        return [...$metrics, 'findings' => $findings];
    }

    private function activeVacancies(): array
    {
        $active = 0;
        $withoutDate = 0;
        foreach (JobListing::query()->available()->withIndexableEmployer()->with(['company.user', 'jobFormDetails'])->lazyById(250) as $job) {
            if ($this->eligibility->indexable($job)) {
                $active++;
                $withoutDate += $job->published_at === null ? 1 : 0;
            }
        }

        return ['active_jobs' => $active, 'jobs_without_publication_date' => $withoutDate];
    }

    private function validJobSchema(array $schema, string $url): bool
    {
        $remote = ($schema['jobLocationType'] ?? null) === 'TELECOMMUTE';
        $date = $schema['datePosted'] ?? null;
        $expiry = $schema['validThrough'] ?? null;

        return preg_match('~\A/jobs/[^/]+\z~D', $this->pathOnly($url)) === 1
            && ($schema['url'] ?? $url) === $url
            && filled($schema['hiringOrganization']['name'] ?? null)
            && filled($schema['description'] ?? null) && filled($schema['title'] ?? null)
            && is_string($date) && strtotime($date) !== false && strtotime($date) <= now()->timestamp
            && ($remote ? ! empty($schema['applicantLocationRequirements']) : ! empty($schema['jobLocation']))
            && ($expiry === null || (is_string($expiry) && strtotime($expiry) > now()->timestamp));
    }

    private function brokenLink(string $url): bool
    {
        $visited = [];
        for ($hop = 0; $hop < 4; $hop++) {
            if (isset($visited[$url])) {
                return true;
            }
            $visited[$url] = true;
            $response = $this->request($url);
            if (! $response->isRedirect()) {
                return $response->getStatusCode() >= 400;
            }
            $destination = $response->headers->get('Location');
            if ($destination === null) {
                return true;
            }
            if (str_starts_with($destination, '/') && ! str_starts_with($destination, '//')) {
                $destination = PublicPage::absoluteUrl($destination);
            }
            if (! $this->isLocal($destination)) {
                return false;
            }
            $url = $destination;
        }

        return true;
    }

    /** @return array{list<string>, list<string>, list<array<string,mixed>>} */
    public function sitemaps(): array
    {
        $index = PublicPage::absoluteUrl(route('web.sitemap.index', absolute: false));
        $findings = [];
        $robots = $this->request(PublicPage::absoluteUrl(route('web.robots', absolute: false)));
        if ($robots->getStatusCode() !== 200 || ! str_contains($robots->getContent() ?: '', 'Sitemap: '.$index)) {
            $findings[] = $this->issue('sitemap', PublicPage::absoluteUrl(route('web.robots', absolute: false)));
        }
        $maps = $this->locations($index, 'sitemapindex', $findings);
        $urls = [];
        foreach ($maps as $map) {
            if (! $this->isLocal($map)) {
                $findings[] = $this->issue('sitemap', $index);

                continue;
            }
            foreach ($this->locations($map, 'urlset', $findings) as $url) {
                if (! $this->isLocal($url) || isset($urls[$url])) {
                    $findings[] = $this->issue('sitemap', $map);

                    continue;
                }
                $urls[$url] = true;
            }
        }

        return [$maps, array_keys($urls), $findings];
    }

    private function expiredFindings(array $urls, int $limit): array
    {
        $findings = [];
        $listed = array_fill_keys($urls, true);
        $candidates = JobListing::query()->whereNotNull('published_at')
            ->where(fn ($query) => $query->where('status', JobStatus::Closed)->orWhere('expires_at', '<=', now())
                ->orWhereHas('jobFormDetails', fn ($details) => $details->whereNotNull('data->conditions->application_deadline')))
            ->with('jobFormDetails')->latest('id')->limit($limit)->get();
        foreach ($candidates as $job) {
            if ($job->status !== JobStatus::Closed && $this->eligibility->deadline($job)?->lessThanOrEqualTo(now()) !== true) {
                continue;
            }
            $url = PublicPage::absoluteUrl(route('web.jobs.show', ['slug' => $job->slug], absolute: false));
            $response = $this->request($url);
            if (isset($listed[$url]) || ($response->isSuccessful() && ! $this->isNoindex($response, $this->html($response)))) {
                $findings[] = $this->issue('expired_job', $url);
            }
        }

        return $findings;
    }

    private function locations(string $url, string $root, array &$findings): array
    {
        $response = $this->request($url);
        $body = $response->getContent();
        $document = new DOMDocument;
        if ($response->getStatusCode() !== 200 || ! is_string($body) || strlen($body) > SitemapService::MAX_BYTES
            || ! @$document->loadXML($body, LIBXML_NONET) || $document->documentElement?->localName !== $root
            || $document->documentElement->namespaceURI !== 'http://www.sitemaps.org/schemas/sitemap/0.9') {
            $findings[] = $this->issue('sitemap', $url, ['status' => $response->getStatusCode()]);

            return [];
        }
        $nodes = $document->getElementsByTagNameNS('http://www.sitemaps.org/schemas/sitemap/0.9', 'loc');
        if ($nodes->length > SitemapService::MAX_URLS) {
            $findings[] = $this->issue('sitemap', $url);

            return [];
        }

        return array_map(static fn (DOMElement $node): string => trim($node->textContent), iterator_to_array($nodes));
    }

    private function request(string $url): Response
    {
        if (! isset($this->responses[$url])) {
            $original = app('request');
            try {
                $request = Request::create($url, 'GET', server: ['HTTP_ACCEPT' => 'text/html, application/xml', 'HTTP_USER_AGENT' => 'JobBoardSeoAudit']);
                $this->responses[$url] = $this->kernel->handle($request);
            } finally {
                app()->instance('request', $original);
            }
        }

        return $this->responses[$url];
    }

    private function html(Response $response): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.($response->getContent() ?: '<html></html>'), LIBXML_NONET);

        return new DOMXPath($document);
    }

    private function text(DOMXPath $document, string $query): string
    {
        return trim($document->query($query)->item(0)->nodeValue ?? '');
    }

    private function isNoindex(Response $response, DOMXPath $document): bool
    {
        return str_contains((string) $response->headers->get('X-Robots-Tag'), 'noindex')
            || str_contains($this->text($document, '//head/meta[@name="robots"]/@content'), 'noindex');
    }

    private function localLink(DOMElement $anchor): ?string
    {
        $href = explode('#', $anchor->getAttribute('href'), 2)[0];
        if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
            $href = PublicPage::absoluteUrl($href);
        }

        return $this->isLocal($href) ? $href : null;
    }

    private function isLocal(string $url): bool
    {
        $origin = PublicPage::absoluteUrl(route('web.public.home', absolute: false));

        return $url === $origin || str_starts_with($url, $origin.'/') || str_starts_with($url, $origin.'?');
    }

    private function issue(string $check, string $url, array $context = []): array
    {
        return ['check' => $check, 'path' => $this->relative($url), 'context' => $context];
    }

    private function relative(string $url): string
    {
        return (parse_url($url, PHP_URL_PATH) ?: '/').(($query = parse_url($url, PHP_URL_QUERY)) === null ? '' : '?'.$query);
    }

    private function pathOnly(string $url): string
    {
        return parse_url(PageAddress::decode($url), PHP_URL_PATH) ?: '/';
    }
}
