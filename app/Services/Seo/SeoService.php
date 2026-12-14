<?php

namespace App\Services\Seo;

use App\Data\Seo\PageMetadata;
use App\Models\Seo\SeoSetting;
use App\Models\Seo\SeoTemplate;
use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\Social\SocialCards;
use App\Support\PageAddress;
use App\Support\PublicPage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Locale;

final readonly class SeoService
{
    public const SHARE_IMAGE = '/pwa/jobboard-share.png';

    public function __construct(
        private ManagedLanguage $languages,
        private SeoConfiguration $configuration,
        private PublicSeoPaths $paths,
        private SocialCards $socialCards,
    ) {}

    /**
     * @param  array<string, scalar|null>  $variables
     * @param  list<array{title: string, url: string}>  $breadcrumbs
     * @param  array<string, mixed>  $schema
     * @param  list<string>|null  $locales
     */
    public function metadata(
        string $path,
        string $title,
        string $description,
        bool $indexable,
        bool $localized,
        int $page,
        string $type,
        array $variables,
        array $breadcrumbs,
        array $schema,
        ?array $locales,
    ): PageMetadata {
        $locale = app()->getLocale();
        $overrideVersions = $this->configuration->overridesByLocale($path);
        $overrides = $overrideVersions[$locale] ?? [];
        $settings = $this->settingsByLocale();
        $templates = $this->templatesByLocale(self::templateType($path));
        $template = $templates[$locale] ?? [];
        $brand = (string) config('app.name');
        $suffix = trim((string) ($settings[$locale]['title_suffix'] ?? '')) ?: $brand;
        $replacements = [
            'locale' => $locale,
            'brand_name' => $brand,
            'site_name' => $this->plain($settings[$locale]['site_name'] ?? null) ?: $brand,
            'title_suffix' => $suffix,
            'title' => $title,
            'description' => $description,
            'page_title' => $title,
            'page_description' => $description,
            ...$variables,
        ];
        $title = $this->plain($overrides['title'] ?? null)
            ?: SeoConfiguration::renderPattern($template['title'] ?? null, $replacements)
            ?: __('seo.jobs.title', ['title' => $title, 'site' => $suffix]);
        $description = $this->plain($overrides['description'] ?? null)
            ?: SeoConfiguration::renderPattern($template['description'] ?? null, $replacements)
            ?: $this->plain($description)
            ?: $this->plain($settings[$locale]['description'] ?? null);
        $description = Str::limit($description, 157);

        $robots = $overrides['robots'] ?? $template['robots'] ?? null;
        $indexable = ! config('app.private_site') && $indexable && ($settings[$locale]['indexing_enabled'] ?? true) && ! str_contains($robots ?? '', 'noindex');
        $follow = ! config('app.private_site') && ! str_contains($robots ?? '', 'nofollow');
        $canonicalPath = $this->canonicalPath($path, $overrides['canonical_path'] ?? null, $locale);
        $canonical = $indexable ? $this->url($canonicalPath, $localized ? $locale : null, $page) : null;
        $activeLocales = $localized && $indexable && $canonicalPath === $path ? $this->languages->activeLanguages()->pluck('code')->all() : [];
        $alternates = [];
        foreach (array_intersect($activeLocales, $locales ?? $activeLocales) as $code) {
            $translated = $overrideVersions[$code] ?? [];
            if (($settings[$code]['indexing_enabled'] ?? true)
                && ! str_contains($translated['robots'] ?? $templates[$code]['robots'] ?? '', 'noindex')
                && $this->canonicalPath($path, $translated['canonical_path'] ?? null, $code) === $path) {
                $alternates[$code] = $this->url($path, $code, $page);
            }
        }
        if (count($alternates) > 1 && isset($alternates[$locale])) {
            $default = $activeLocales[0] ?? null;
            $alternates['x-default'] = $locales === null && isset($alternates[$default])
                ? $this->url($path, null, $page)
                : reset($alternates);
        } else {
            $alternates = [];
        }

        $structuredDataEnabled = $canonical !== null && ($settings[$locale]['structured_data_enabled'] ?? true);
        $structuredData = $structuredDataEnabled
            ? $this->graph($canonical, $title, $description, $brand, $locale, $type, $breadcrumbs, $schema)
            : [];
        $socialDescription = $this->plain($overrides['og_description'] ?? null) ?: SeoConfiguration::renderPattern($template['og_description'] ?? null, $replacements) ?: $description;
        $socialTitle = $this->plain($overrides['og_title'] ?? null) ?: SeoConfiguration::renderPattern($template['og_title'] ?? null, $replacements) ?: $title;
        $explicitImage = $this->localImage($overrides['og_image_path'] ?? $template['og_image_path'] ?? $settings[$locale]['og_image_path'] ?? null);
        $socialCard = $explicitImage === null && $indexable && $canonicalPath === $path && $page === 1
            ? $this->socialCards->describe($path, $locale, $brand, $replacements)
            : null;
        $socialImage = $socialCard === null
            ? PublicPage::absoluteUrl($explicitImage ?? self::SHARE_IMAGE)
            : $this->socialCards->url($socialCard);

        return new PageMetadata(
            title: $title,
            description: $description,
            canonical: $canonical,
            robots: $indexable && $follow ? null : ($indexable ? 'index' : 'noindex').($follow ? ', follow' : ', nofollow'),
            alternates: $alternates,
            socialTitle: $socialTitle,
            socialDescription: $socialDescription,
            socialImage: $socialImage,
            socialLocale: str_replace('-', '_', $locale).(str_contains($locale, '-') || str_contains($locale, '_') ? '' : '_'.$this->territory($locale)),
            socialType: $type === 'article' ? 'article' : 'website',
            twitterTitle: $this->plain($overrides['twitter_title'] ?? null) ?: $socialTitle,
            twitterDescription: $this->plain($overrides['twitter_description'] ?? null) ?: $socialDescription,
            twitterImage: ($twitter = $this->localImage($overrides['twitter_image'] ?? null)) !== null
                ? PublicPage::absoluteUrl($twitter)
                : $socialImage,
            structuredDataEnabled: $structuredDataEnabled,
            schema: $structuredData,
            sitemapEligible: $indexable && $canonicalPath === $path && ($settings[$locale]['sitemap_enabled'] ?? true) && ($overrides['sitemap_enabled'] ?? true),
            socialCard: $socialCard,
        );
    }

    public static function templateType(string $path): string
    {
        return match (true) {
            $path === '/' => 'home',
            $path === '/jobs' => 'jobs',
            $path === '/companies' => 'companies',
            $path === '/job-categories' => 'categories',
            $path === '/job-locations' => 'locations',
            str_starts_with($path, '/jobs/') => 'job',
            str_starts_with($path, '/companies/') => 'company',
            str_starts_with($path, '/job-categories/') => 'category',
            str_starts_with($path, '/job-locations/') => 'location',
            str_starts_with($path, '/landing/') => 'landing',
            default => 'page',
        };
    }

    public function settingsByLocale(): array
    {
        return Schema::hasTable((new SeoSetting)->getTable()) ? SeoSetting::query()->pluck('data', 'locale')->all() : [];
    }

    public function templatesByLocale(string $type): array
    {
        return Schema::hasTable((new SeoTemplate)->getTable())
            ? SeoTemplate::query()->where('type', $type)->pluck('data', 'locale')->all()
            : [];
    }

    public function url(string $path, ?string $locale = null, int $page = 1): string
    {
        $query = array_filter(['lang' => $locale, 'page' => $page > 1 ? $page : null]);
        $url = PublicPage::absoluteUrl($path);

        return $query === [] ? $url : PageAddress::encode($url.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    }

    public function canonicalPath(string $path, ?string $override, string $locale): string
    {
        if ($override === null || $override === $path) {
            return $path;
        }

        return $this->paths->targetExists($override, $locale) && $this->configuration->redirect($override) === null ? $override : $path;
    }

    private function graph(string $url, string $title, string $description, string $brand, string $locale, string $type, array $breadcrumbs, array $schema): array
    {
        $nodes = [];
        if ($type === 'home') {
            $origin = PublicPage::absoluteUrl(route('web.public.home', absolute: false));
            $nodes[] = ['@type' => 'Organization', '@id' => $origin.'/#organization', 'name' => $brand, 'url' => $origin,
                'logo' => PublicPage::absoluteUrl('/pwa/icon-512.png')];
            $nodes[] = ['@type' => 'WebSite', '@id' => $origin.'/#website', 'name' => $brand, 'url' => $origin,
                'publisher' => ['@id' => $origin.'/#organization'], 'inLanguage' => $locale];
        }
        if ($type !== 'job') {
            $nodes[] = [
                '@type' => match ($type) {
                    'companies', 'jobs', 'discovery', 'landing', 'editorial' => 'CollectionPage',
                    'about' => 'AboutPage',
                    'contact' => 'ContactPage',
                    default => 'WebPage',
                },
                'name' => $title,
                'url' => $url,
                'description' => $description,
                'inLanguage' => str_replace('_', '-', $locale),
            ];
        }
        if ($breadcrumbs !== []) {
            $nodes[] = ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(
                static fn (array $crumb, int $position): array => [
                    '@type' => 'ListItem', 'position' => $position + 1, 'name' => $crumb['title'], 'item' => $crumb['url'],
                ],
                $breadcrumbs, array_keys($breadcrumbs),
            )];
        }
        if ($schema !== []) {
            $nodes[] = $schema;
        }

        return $nodes === [] ? [] : ['@context' => 'https://schema.org', '@graph' => $nodes];
    }

    private function plain(?string $value): string
    {
        return Str::squish(PublicPage::plain($value));
    }

    private function localImage(?string $path): ?string
    {
        $valid = $path !== null && preg_match('~\A/(?:[a-zA-Z0-9._-]+/)*[a-zA-Z0-9._-]+\.(?:png|jpe?g|webp|avif)\z~D', $path)
            && ! preg_match('~(?:^|/)\.\.?/~', $path) && is_file(public_path(ltrim($path, '/')));

        return $valid ? $path : null;
    }

    private function territory(string $locale): string
    {
        $likely = Locale::addLikelySubtags($locale);

        return (is_string($likely) ? Locale::getRegion($likely) : null) ?: strtoupper($locale);
    }
}
