<?php

namespace App\Services\Localization;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Translation\Translator;
use stdClass;

final class ManagedLanguage
{
    public const CODE = '(?:[a-z]{2,3}(?:-[A-Za-z]{3}){0,3}|[a-z]{4,8})(?:-[A-Za-z]{4})?(?:-[A-Za-z]{2}|-[0-9]{3})?(?:-(?:[A-Za-z0-9]{5,8}|[0-9][A-Za-z0-9]{3})){0,2}';

    public const MAX_CODE_LENGTH = 42;

    private const RTL_SCRIPTS = [
        'adlm', 'arab', 'armi', 'avst', 'chrs', 'elym', 'hatr', 'hebr', 'hung',
        'khar', 'lydi', 'mand', 'mani', 'mend', 'narb', 'nbat', 'nkoo', 'orkh',
        'ougr', 'palm', 'phli', 'phlp', 'phlv', 'phnx', 'prti', 'rohg', 'samr',
        'sarb', 'sogd', 'sogo', 'syrc', 'thaa', 'yezi',
    ];

    private const RTL_LANGUAGES = ['ar', 'ckb', 'dv', 'fa', 'he', 'iw', 'ji', 'ks', 'nqo', 'ps', 'sd', 'syr', 'ug', 'ur', 'yi'];

    public function __construct(private UiLanguageCatalog $ui) {}

    public static function validTranslationKey(string|int $key): bool
    {
        return is_string($key)
            && strlen($key) <= 160
            && preg_match('/\A[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)+\z/', $key) === 1
            && array_intersect(explode('.', $key), ['__proto__', 'constructor', 'prototype']) === [];
    }

    public static function direction(string $locale): string
    {
        $subtags = explode('-', strtolower(str_replace('_', '-', $locale)));
        $language = array_shift($subtags);
        foreach ($subtags as $subtag) {
            if (preg_match('/\A[a-z]{4}\z/', $subtag)) {
                return in_array($subtag, self::RTL_SCRIPTS, true) ? 'rtl' : 'ltr';
            }
        }

        return in_array($language, self::RTL_LANGUAGES, true) ? 'rtl' : 'ltr';
    }

    public function adminCatalog(): Collection
    {
        return $this->coverages(DB::table('managed_languages')->orderByDesc('is_default')->orderBy('code')->get());
    }

    public function publicCatalog(int $page): Paginator
    {
        return DB::table('managed_languages')->where('active', true)
            ->orderByDesc('is_default')->orderBy('code')->simplePaginate(50, ['code', 'name', 'is_default'], page: $page);
    }

    public function requireAvailable(string $locale, bool $public = false): void
    {
        abort_unless(DB::table('managed_languages')->where('code', $locale)
            ->when($public, fn ($query) => $query->where('active', true))->exists(), 404);
    }

    public function version(string $locale, ?int $number = null): array
    {
        return [
            ...$this->translationPayload($locale, $number),
            'versions' => DB::table('translation_versions')->where('locale', $locale)->latest('version')
                ->limit(100)->get(['version', 'actor_id', 'created_at']),
        ];
    }

    /** @param list<string>|null $groups */
    public function publishedVersion(string $locale, ?array $groups = null): array
    {
        $this->requireAvailable($locale, public: true);

        if ($groups !== null) {
            return $this->groupedPayload($locale, $groups);
        }

        $payload = $this->translationPayload($locale);
        $payload['entries'] = (object) array_filter((array) $payload['entries'], self::validTranslationKey(...), ARRAY_FILTER_USE_KEY);

        return $payload;
    }

    /** @param list<string> $groups */
    private function groupedPayload(string $locale, array $groups): array
    {
        $fallbacks = $this->fallbacks($locale, DB::table('managed_languages')->where('is_default', true)->value('code'));
        $versions = $this->latestVersions(collect($fallbacks), public: true);
        $catalogs = [];
        $publicKeys = [];
        foreach ($fallbacks as $code) {
            $catalogs[$code] = array_filter(
                $this->ui->entries($code),
                static fn (string $key): bool => in_array(Str::before($key, '.'), $groups, true),
                ARRAY_FILTER_USE_KEY,
            );
            $publicKeys += $catalogs[$code];
        }

        $entries = [];
        foreach ($catalogs as $code => $catalog) {
            $overrides = array_filter($this->entries($versions->get($code)), UiLanguageCatalog::translated(...));
            $entries = array_replace($entries, $catalog, array_intersect_key($overrides, $publicKeys));
        }

        return [
            'locale' => $locale, 'version' => $versions->get($locale)->version ?? 0,
            'groups' => $groups, 'entries' => (object) $entries,
        ];
    }

    /** @return list<string> */
    public function fallbacks(string $locale, ?string $default = null): array
    {
        $codes = ['en', config('app.fallback_locale'), $default];
        $parent = '';
        foreach (explode('-', $locale) as $subtag) {
            $parent = $parent === '' ? $subtag : $parent.'-'.$subtag;
            $codes[] = $parent;
        }

        // A selected locale takes precedence if it also appears as a configured fallback.
        return array_values(array_reverse(array_unique(array_reverse(array_filter($codes, 'is_string')))));
    }

    /**
     * @param  list<string>  $locales
     * @return Collection<string, array>
     */
    public function publicOverrides(array $locales): Collection
    {
        return $this->latestVersions(collect($locales), public: true)
            ->map(fn (stdClass $version): array => array_filter($this->entries($version), self::validTranslationKey(...), ARRAY_FILTER_USE_KEY))
            ->filter();
    }

    public function translatorFor(string $locale): Translator
    {
        $default = DB::table('managed_languages')->where('is_default', true)->value('code');
        $fallbacks = $this->fallbacks($locale, $default);
        $loader = Lang::getLoader();
        $publications = $this->publicOverrides($fallbacks);
        $translator = new Translator($loader instanceof PublishedTranslationManager
            ? $loader->isolated($fallbacks, $publications)
            : $loader, $locale);
        $translator->setFallback(config('app.fallback_locale', 'en'));
        $translator->determineLocalesUsing(fn (array $locales): array => array_reverse($this->fallbacks($locales[0] ?? $locale, $default)));

        return $translator;
    }

    /** @param Collection<string, array> $overrides */
    public function configureTranslator(Translator $translator, string $locale, ?string $default, Collection $overrides): void
    {
        $translator->determineLocalesUsing(fn (array $locales): array => array_reverse(
            $this->fallbacks($locales[0] ?? $locale, $default),
        ));

        app(PublishedTranslationLoader::class)->prime($this->fallbacks($locale, $default), $overrides);
    }

    private function translationPayload(string $locale, ?int $number = null): array
    {
        $version = $this->latest($locale, $number);
        abort_if($number !== null && $version === null, 404);

        return ['locale' => $locale, 'version' => $version->version ?? 0, 'entries' => (object) $this->entries($version)];
    }

    public function latest(string $locale, ?int $version = null): ?stdClass
    {
        return DB::table('translation_versions')->where('locale', $locale)
            ->when($version, fn ($q) => $q->where('version', $version))
            ->latest('version')->first(['version', 'entries', 'created_at']);
    }

    public function entries(?stdClass $version): array
    {
        return $version ? json_decode($version->entries, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function baseline(): array
    {
        return $this->shippedEntries('en');
    }

    public function shippedEntries(string $locale): array
    {
        return $this->ui->entries($locale) + $this->installedEntries($locale);
    }

    /** @param list<string>|null $groups */
    public function manifest(string $locale, ?array $groups): array
    {
        $this->requireAvailable($locale, public: true);
        $groups ??= $this->ui->groups();
        $payload = $this->groupedPayload($locale, $groups);
        $entries = (array) $payload['entries'];
        $versions = [];
        foreach ($groups as $group) {
            $prefix = $group.'.';
            $lines = array_filter($entries, static fn (string $key): bool => str_starts_with($key, $prefix), ARRAY_FILTER_USE_KEY);
            ksort($lines);
            $versions[] = ['group' => $group, 'revision' => hash('sha256', json_encode($lines, JSON_THROW_ON_ERROR))];
        }

        return ['locale' => $locale, 'version' => $payload['version'], 'groups' => $versions];
    }

    public function coverage(stdClass $language): array
    {
        return $this->coverages(collect([$language]))->sole();
    }

    /**
     * @param  Collection<int, stdClass>  $languages
     * @return Collection<int, array>
     */
    public function coverages(Collection $languages): Collection
    {
        $defaultLocale = $languages->firstWhere('is_default', true)->code
            ?? DB::table('managed_languages')->where('is_default', true)->value('code');
        $locales = $languages->pluck('code')->when($defaultLocale, fn (Collection $codes) => $codes->push($defaultLocale));
        $versions = $this->latestVersions($locales);
        $baseline = $this->baseline() + $this->entries($versions->get($defaultLocale));

        return $languages->map(function (stdClass $language) use ($baseline, $versions): array {
            $available = $this->ui->entries($language->code) + $this->installedEntries($language->code) + $this->entries($versions->get($language->code));

            return $this->coverageFor($language, $baseline, $available);
        });
    }

    private function latestVersions(Collection $locales, bool $public = false): Collection
    {
        $latest = DB::table('translation_versions as lookup')
            ->whereColumn('lookup.locale', 'registry.code')
            ->select('lookup.id')->orderByDesc('lookup.version')->limit(1);

        return DB::table('managed_languages as registry')
            ->whereIn('registry.code', $locales->unique())
            ->when($public, fn ($query) => $query->where('registry.active', true))
            ->join('translation_versions as revisions', fn (JoinClause $join) => $join->where('revisions.id', '=', $latest))
            ->get(['revisions.locale', 'revisions.version', 'revisions.entries'])->keyBy('locale');
    }

    public function installedEntries(string $locale): array
    {
        $groups = once(static fn (): array => array_unique([
            'validation', 'auth', 'pagination', 'passwords',
            ...array_map(static fn (string $path): string => pathinfo($path, PATHINFO_FILENAME), glob(lang_path('en/*.php')) ?: []),
        ]));
        $catalog = [];
        $loader = Lang::getLoader();
        $files = $loader instanceof PublishedTranslationManager ? $loader->filesOnly() : $loader;
        foreach ($groups as $group) {
            $catalog[$group] = $files->load($locale, $group);
        }

        return array_filter(Arr::dot($catalog), 'is_string');
    }

    private function coverageFor(stdClass $language, array $baseline, array $available): array
    {
        $missing = array_diff_key($baseline, $available);

        return [
            'code' => $language->code, 'name' => $language->name,
            'active' => (bool) $language->active, 'is_default' => (bool) $language->is_default,
            'translation_percent' => round(100 * (1 - count($missing) / max(1, count($baseline))), 1),
            'missing' => array_keys($missing),
        ];
    }
}
