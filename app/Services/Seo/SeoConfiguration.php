<?php

namespace App\Services\Seo;

use App\Models\Seo\SeoAuditResult;
use App\Models\Seo\SeoLandingPage;
use App\Models\Seo\SeoMetadata;
use App\Models\Seo\SeoRedirect;
use App\Models\Seo\SeoRevision;
use App\Models\Seo\SeoSetting;
use App\Models\Seo\SeoTemplate;
use App\Support\PublicPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class SeoConfiguration
{
    public const TEMPLATE_TYPES = ['home', 'jobs', 'job', 'companies', 'company', 'categories', 'category', 'locations', 'location', 'landing', 'page'];

    public const TOKENS = [
        'title', 'site_name', 'location', 'company', 'category', 'count', 'description', 'query',
        'job_title', 'company_name', 'city', 'region', 'country', 'category_name', 'vacancy_count', 'jobs_count', 'locale',
        'brand_name', 'page_title', 'page_description', 'title_suffix',
        'subcategory', 'profession', 'profession_name', 'specialization', 'salary_min', 'salary_max', 'currency', 'company_count',
    ];

    public const SETTINGS_FLAGS = ['indexing_enabled', 'sitemap_enabled', 'structured_data_enabled'];

    public const SETTINGS_FIELDS = ['site_name', 'title_suffix', 'description', 'og_image_path', ...self::SETTINGS_FLAGS];

    public const METADATA_FIELDS = [
        'title', 'description', 'robots', 'canonical_path', 'og_title', 'og_description', 'og_image_path',
        'twitter_title', 'twitter_description', 'twitter_image', 'sitemap_enabled',
    ];

    public const TEMPLATE_FIELDS = ['title', 'description', 'robots', 'og_title', 'og_description', 'og_image_path'];

    public const LANDING_CONTENT = ['title', 'summary', 'body', 'search_path'];

    public const DOCUMENTS = [
        'settings' => SeoSetting::class,
        'templates' => SeoTemplate::class,
        'metadata' => SeoMetadata::class,
        'landings' => SeoLandingPage::class,
        'redirects' => SeoRedirect::class,
        'revisions' => SeoRevision::class,
        'audit' => SeoAuditResult::class,
    ];

    public function settings(string $locale): array
    {
        $defaults = array_fill_keys(self::SETTINGS_FLAGS, true);
        $data = $this->available(SeoSetting::class)
            ? SeoSetting::query()->where('locale', $locale)->first()?->data
            : null;

        return [...$defaults, ...($data ?? [])];
    }

    public function overrides(string $path, string $locale): array
    {
        return $this->overridesByLocale($path)[$locale] ?? [];
    }

    /** @return array<string, array> */
    public function overridesByLocale(string $path): array
    {
        return $this->available(SeoMetadata::class)
            ? SeoMetadata::query()->where('path', $path)->pluck('data', 'locale')->all()
            : [];
    }

    public function template(string $type, string $locale): ?array
    {
        return $this->available(SeoTemplate::class)
            ? SeoTemplate::query()->where('type', $type)->where('locale', $locale)->first()?->data
            : null;
    }

    public function redirect(string $path): ?SeoRedirect
    {
        return $this->available(SeoRedirect::class)
            ? SeoRedirect::query()->where('source_path', $path)->where('enabled', true)->first()
            : null;
    }

    public function publishedLanding(string $slug, string $locale): ?SeoLandingPage
    {
        if (! $this->available(SeoLandingPage::class)) {
            return null;
        }
        $landing = $this->publicLandings()->where('slug', $slug)->where('locale', $locale)->first();

        return $landing ? $this->publishedRecord($landing) : null;
    }

    /** @return Collection<int, SeoLandingPage> */
    public function indexableLandings(?string $locale = null): Collection
    {
        return $this->available(SeoLandingPage::class)
            ? $this->publicLandings()->where('published_indexable', true)->when($locale, fn (Builder $query) => $query->where('locale', $locale))
                ->orderBy('locale')->orderBy('slug')->get()->each($this->publishedRecord(...))
            : new Collection;
    }

    /** @param array<string, string|int> $context */
    public static function renderTemplate(array $data, array $context): array
    {
        $context['brand_name'] = (string) config('app.name');
        $context['site_name'] = trim((string) ($context['site_name'] ?? '')) ?: $context['brand_name'];
        $context += [
            'title_suffix' => $context['brand_name'],
            'page_title' => $context['title'] ?? '',
            'job_title' => $context['title'] ?? '',
            'page_description' => $context['description'] ?? '',
            'company_name' => $context['company'] ?? '',
            'category_name' => $context['category'] ?? '',
            'locale' => $data['locale'] ?? '',
        ];
        foreach (['title', 'description', 'og_title', 'og_description'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = self::renderPattern($data[$field], $context);
            }
        }

        return $data;
    }

    /** @param array<string, scalar|null> $values */
    public static function renderPattern(?string $pattern, array $values): string
    {
        if ($pattern === null) {
            return '';
        }
        $parts = preg_split('/\s+(?:\||·|—)\s+/u', $pattern) ?: [];
        $rendered = [];
        foreach ($parts as $part) {
            preg_match_all('/\{([a-z_]+)\}/', $part, $keys);
            foreach ($keys[1] as $key) {
                if (! filled($values[$key] ?? null)) {
                    continue 2;
                }
            }
            $rendered[] = strtr($part, array_combine($keys[0], array_map(static fn (string $key): string => (string) $values[$key], $keys[1])));
        }

        return Str::squish(PublicPage::plain(implode(' · ', $rendered)));
    }

    /** @return Builder<SeoLandingPage> */
    private function publicLandings(): Builder
    {
        return SeoLandingPage::query()->whereNotNull('published_data')->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    private function publishedRecord(SeoLandingPage $landing): SeoLandingPage
    {
        $data = $landing->published_data ?? throw new \LogicException('Unpublished landing page.');

        return $landing->forceFill([...$data, 'indexable' => $landing->published_indexable, 'approved' => true]);
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private function available(string $model): bool
    {
        return once(fn () => Schema::hasTable((new $model)->getTable()));
    }
}
