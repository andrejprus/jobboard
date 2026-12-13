<?php

namespace App\Services\Seo;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Seo\SeoMetadata;
use App\Models\Seo\SeoRedirect;
use App\Queries\Companies\CompanyCatalog;
use App\Queries\ContentManagement\PlatformContent;
use App\Queries\ContentManagement\PublicEditorial;
use App\Queries\Jobs\JobQuery;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Queries\Seo\PublishedLandingJobs;
use App\Queries\Seo\ReferenceSeoCatalog;
use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Illuminate\Support\Facades\Schema;

final readonly class SitemapService
{
    public const SECTIONS = ['pages', 'categories', 'subcategories', 'professions', 'positions', 'skills', 'countries', 'regions', 'cities', 'landing-pages', 'articles'];

    public const COMPANY_SHARD_SIZE = 1000;

    public const SECTION_SHARD_SIZE = 10_000;

    public const MAX_URLS = 50_000;

    public const MAX_BYTES = 50 * 1024 * 1024;

    public function __construct(
        private JobQuery $jobs,
        private CompanyCatalog $companies,
        private PublicJobDiscovery $discovery,
        private PublicEditorial $editorial,
        private PlatformContent $platformContent,
        private ReferenceSeoCatalog $referenceCatalog,
        private PublishedLandingJobs $landingJobs,
        private ManagedLanguage $languages,
        private SeoConfiguration $configuration,
        private SeoService $seo,
    ) {}

    /** @return list<string> */
    public function index(): array
    {
        $paths = [];
        foreach (self::SECTIONS as $section) {
            $count = count($this->section($section));
            if ($count > self::SECTION_SHARD_SIZE) {
                for ($start = 1; $start <= $count; $start += self::SECTION_SHARD_SIZE) {
                    $paths[] = route('web.sitemap.section-shard', ['section' => $section, 'firstEntry' => $start], absolute: false);
                }
            } elseif ($count > 0) {
                $paths[] = route('web.sitemap.section', compact('section'), absolute: false);
            }
        }
        $companyShards = [];
        foreach ($this->companies->sitemapCompanies()->select('id')->lazyById(1000) as $company) {
            $firstId = $this->companyShard($company->id);
            $companyShards[$firstId] = $firstId;
        }
        foreach ($companyShards as $firstId) {
            if ($this->companyEntries($firstId) !== []) {
                $paths[] = route('web.sitemap.companies', compact('firstId'), absolute: false);
            }
        }
        foreach ($this->jobs->sitemapShards() as $firstId) {
            if ($this->jobEntries($firstId) !== []) {
                $paths[] = route('web.sitemap.jobs', compact('firstId'), absolute: false);
            }
        }

        return array_map(PublicPage::absoluteUrl(...), $paths);
    }

    /** @return list<array{url: string, lastmod: ?string}> */
    public function section(string $section, ?int $firstEntry = null): array
    {
        if ($firstEntry !== null && ($firstEntry < 1 || ($firstEntry - 1) % self::SECTION_SHARD_SIZE !== 0)) {
            return [];
        }
        $entries = match ($section) {
            'pages' => $this->localizedPaths(array_map(
                static fn (string $name): string => route($name, absolute: false),
                ['web.public.home', 'web.public.jobs', 'web.public.jobs-in-europe', 'web.public.companies', 'web.public.about', 'web.public.contact', 'web.public.faq'],
            ), $this->platformContent->policySitemapPaths()),
            'categories', 'subcategories', 'professions', 'countries', 'regions', 'cities' => $this->localizedPaths($this->branchPaths(JobDiscoveryKind::from($section))),
            'landing-pages' => $this->landingEntries(),
            'articles' => $this->editorialEntries(),
            'positions', 'skills' => $this->referenceEntries($section),
            default => [],
        };

        return $firstEntry === null ? $entries : array_slice($entries, $firstEntry - 1, self::SECTION_SHARD_SIZE);
    }

    /** @return list<array{url: string, lastmod: ?string}> */
    public function companyEntries(int $firstId): array
    {
        if ($firstId < 1 || $this->companyShard($firstId) !== $firstId) {
            return [];
        }
        $lastId = $firstId + min(self::COMPANY_SHARD_SIZE - 1, PHP_INT_MAX - $firstId);
        $companies = $this->companies->sitemapCompanies()->whereBetween('id', [$firstId, $lastId])
            ->orderBy('id')->get(['id', 'slug']);
        $paths = $companies->mapWithKeys(static fn ($company): array => [route('web.public.company', ['slug' => $company->slug], absolute: false) => null])->all();

        return $this->canonicalPaths($paths);
    }

    /** @return list<array{url: string, lastmod: ?string}> */
    public function jobEntries(int $firstId): array
    {
        $paths = [];
        foreach ($this->jobs->sitemapEntries($firstId) as $job) {
            $paths[route('web.jobs.show', ['slug' => $job['slug']], absolute: false)] = $job['lastmod'];
        }

        return $this->canonicalPaths($paths);
    }

    /** @return list<array{url: string, lastmod: ?string}> */
    public function legacyPages(): array
    {
        $companies = $this->companies->sitemapSlugs();
        $companyPaths = array_fill_keys(array_map(static fn (string $slug): string => route('web.public.company', ['slug' => $slug], absolute: false), $companies), null);

        return [
            ...$this->section('pages'),
            ...$this->localizedPaths($this->discoveryPaths(JobDiscoveryKind::Categories)),
            ...$this->localizedPaths($this->discoveryPaths(JobDiscoveryKind::Countries)),
            ...$this->canonicalPaths($companyPaths),
        ];
    }

    private function branchPaths(JobDiscoveryKind $kind): array
    {
        $rootKind = $kind->belongsToGeography() ? JobDiscoveryKind::Countries : JobDiscoveryKind::Categories;
        $root = $kind->pagePath();

        return array_values(array_filter($this->discoveryPaths($rootKind), static fn (string $path): bool => (
            $path === $root ? $kind === $rootKind : str_starts_with($path, $root.'/'.$kind->value.'/')
        )));
    }

    /** @return list<string> */
    private function discoveryPaths(JobDiscoveryKind $kind): array
    {
        return once(function () use ($kind): array {
            $root = $kind->pagePath();
            $paths = [];
            $this->appendDiscoveryPaths($kind, null, $paths);

            return $paths === [] ? [] : [$root, ...array_keys($paths)];
        });
    }

    private function appendDiscoveryPaths(JobDiscoveryKind $kind, ?int $id, array &$paths): void
    {
        foreach ($this->discovery->sitemapNodes($kind, $id) as $child) {
            $path = $child['kind']->pagePath($child['id']);
            if (isset($paths[$path])) {
                continue;
            }
            $paths[$path] = true;
            if ($child['kind']->belongsToGeography() && $child['kind']->childKind() !== null) {
                $this->appendDiscoveryPaths($child['kind'], $child['id'], $paths);
            }
        }
    }

    /** @param array<string, ?string> $paths */
    private function canonicalPaths(array $paths): array
    {
        $locale = $this->languages->activeLanguages()->first()->code ?? app()->getLocale();
        $overrides = $this->overrides(array_keys($paths));
        $settings = $this->configuration->settings($locale);

        return $this->entries($paths, $overrides, $settings, $locale, localized: false);
    }

    /**
     * @param  list<string>  $paths
     * @param  array<string, array<string, string>>  $published
     */
    private function localizedPaths(array $paths, array $published = []): array
    {
        $paths = array_fill_keys($paths, null);
        $publishedPaths = array_merge([], ...array_values($published));
        $allPaths = array_keys($paths + $publishedPaths);
        if ($allPaths === []) {
            return [];
        }
        $overrides = $this->overrides($allPaths);
        $settings = $this->seo->settingsByLocale();
        $templates = [];
        foreach (array_unique(array_map(SeoService::templateType(...), $allPaths)) as $type) {
            $templates[$type] = $this->seo->templatesByLocale($type);
        }
        $entries = [];
        foreach ($this->languages->activeLanguages()->pluck('code') as $locale) {
            array_push($entries, ...$this->entries($paths + ($published[$locale] ?? []), $overrides, $settings[$locale] ?? [], $locale, templates: $templates));
        }

        return $entries;
    }

    private function landingEntries(): array
    {
        $landings = $this->configuration->indexableLandings();
        $overrides = $this->overrides($landings->map(fn ($landing): string => route('web.public.landing', ['slug' => $landing->slug], absolute: false))->unique()->values()->all());
        $entries = [];
        foreach ($landings->groupBy('locale') as $locale => $translations) {
            if ($this->languages->activeLanguages()->pluck('code')->doesntContain($locale)) {
                continue;
            }
            $paths = [];
            foreach ($translations as $landing) {
                if ($this->landingJobs->forSearchPath($landing->search_path, limit: 1)->isNotEmpty()) {
                    $paths[route('web.public.landing', ['slug' => $landing->slug], absolute: false)] = $landing->getAttribute('published_at')->toAtomString();
                }
            }
            array_push($entries, ...$this->entries($paths, $overrides, $this->configuration->settings($locale), $locale));
        }

        return $entries;
    }

    private function editorialEntries(): array
    {
        $paths = [];
        $locales = $this->languages->activeLanguages()->pluck('code')->all();
        foreach (PublicEditorial::COLLECTIONS as $collection) {
            $query = $this->editorial->published($collection)->whereIn('locale', $locales);
            foreach ($query->orderBy('locale')->orderBy('slug')->cursor() as $article) {
                $paths[$article->locale][route('web.public.editorial', compact('collection'), absolute: false)] ??= null;
                $paths[$article->locale][$this->editorial->url($collection, $article->slug)] = $article->getAttribute('published_at')->toAtomString();
            }
        }
        $overrides = $this->overrides(array_unique(array_merge([], ...array_values(array_map(array_keys(...), $paths)))));
        $settings = $this->seo->settingsByLocale();
        $entries = [];
        foreach ($paths as $locale => $localized) {
            array_push($entries, ...$this->entries($localized, $overrides, $settings[$locale] ?? [], $locale));
        }

        return $entries;
    }

    private function referenceEntries(string $kind): array
    {
        $original = $localized = [];
        $records = $kind === 'positions' ? $this->referenceCatalog->matchedPositions() : $this->referenceCatalog->skills()->lazyById(256);
        foreach ($records as $record) {
            $path = route('web.public.reference', ['referenceKind' => $kind, 'entry' => $record->id], absolute: false);
            $description = $record instanceof ReferenceEntry ? $record->description : $record->referenceEntry->description;
            if (PublicPage::plain($description) !== '') {
                $original[$path] = null;
            } else {
                $localized[] = $path;
            }
        }

        return [...$this->canonicalPaths($original), ...$this->localizedPaths($localized)];
    }

    private function entries(array $paths, array $overrides, array $settings, string $locale, bool $localized = true, array $templates = []): array
    {
        if (! ($settings['sitemap_enabled'] ?? true) || ! ($settings['indexing_enabled'] ?? true)) {
            return [];
        }
        $entries = [];
        foreach ($paths as $path => $lastmod) {
            $data = $overrides[$locale][$path] ?? [];
            $type = SeoService::templateType($path);
            $default = $templates[$type] ??= $this->seo->templatesByLocale($type);
            if (isset($overrides['redirects'][$path]) || str_contains($data['robots'] ?? $default[$locale]['robots'] ?? '', 'noindex')
                || $this->seo->canonicalPath($path, $data['canonical_path'] ?? null, $locale) !== $path
                || ! ($data['sitemap_enabled'] ?? true)) {
                continue;
            }
            $entries[] = ['url' => $this->seo->url($path, $localized ? $locale : null), 'lastmod' => $lastmod];
        }

        return $entries;
    }

    private function overrides(array $paths): array
    {
        if ($paths === [] || ! Schema::hasTable((new SeoMetadata)->getTable())) {
            return [];
        }
        $overrides = [];
        foreach (array_chunk($paths, 500) as $chunk) {
            foreach (SeoMetadata::query()->whereIn('path', $chunk)->get(['path', 'locale', 'data']) as $record) {
                $overrides[$record->locale][$record->path] = $record->data;
            }
            if (Schema::hasTable((new SeoRedirect)->getTable())) {
                foreach (SeoRedirect::query()->whereIn('source_path', $chunk)->where('enabled', true)->pluck('source_path') as $source) {
                    $overrides['redirects'][$source] = true;
                }
            }
        }

        return $overrides;
    }

    private function companyShard(int $id): int
    {
        return intdiv($id - 1, self::COMPANY_SHARD_SIZE) * self::COMPANY_SHARD_SIZE + 1;
    }
}
