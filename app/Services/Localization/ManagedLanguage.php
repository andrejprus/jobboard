<?php

namespace App\Services\Localization;

use App\Enums\Localization\LocaleDirection;
use App\Models\Localization\ManagedLocale;
use App\Models\Localization\TranslationVersion;
use App\Support\Icons\LucideIconCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use stdClass;

final class ManagedLanguage
{
    /** @var array<string, string>|null */
    private ?array $configuredFallbacks = null;

    /** @var Collection<int, stdClass>|null */
    private ?Collection $activeLanguages = null;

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

    public static function validTranslationKey(string|int $key, bool $allowVendor = false): bool
    {
        if (! is_string($key) || strlen($key) > 160) {
            return false;
        }
        if (str_contains($key, '::')) {
            [$namespace, $key] = explode('::', $key, 2);
            if (! $allowVendor || ! VendorTranslationCatalog::allows($namespace, Str::before($key, '.'))) {
                return false;
            }
        }

        return preg_match('/\A[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)+\z/', $key) === 1
            && array_intersect(explode('.', $key), ['__proto__', 'constructor', 'prototype']) === [];
    }

    public static function direction(string $locale): string
    {
        $subtags = explode('-', strtolower(str_replace('_', '-', $locale)));
        $language = array_shift($subtags);
        foreach ($subtags as $subtag) {
            if (preg_match('/\A[a-z]{4}\z/', $subtag)) {
                return in_array($subtag, self::RTL_SCRIPTS, true) ? LocaleDirection::RightToLeft->value : LocaleDirection::LeftToRight->value;
            }
        }

        return in_array($language, self::RTL_LANGUAGES, true) ? LocaleDirection::RightToLeft->value : LocaleDirection::LeftToRight->value;
    }

    public function adminCatalog(): Collection
    {
        $languages = ManagedLocale::query()->orderByDesc('is_default')->orderBy('code')->get();

        return $this->coverages($languages->map(static fn (ManagedLocale $language): stdClass => (object) $language->getRawOriginal()));
    }

    public function publicCatalog(int $page): Paginator
    {
        $extended = isset($this->activeLanguages()->first()->sort_order);

        return ManagedLocale::query()->where('active', true)
            ->orderByDesc('is_default')->when($extended, static fn (Builder $query) => $query->orderBy('sort_order'))->orderBy('code')
            ->simplePaginate(50, $extended ? ['code', 'name', 'native_name', 'labels', 'is_default', 'direction'] : ['code', 'name', 'is_default'], page: $page)
            ->through(static fn (ManagedLocale $language): stdClass => (object) $language->getRawOriginal());
    }

    /** @return Collection<int, stdClass> */
    public function activeLanguages(): Collection
    {
        return $this->activeLanguages ??= ManagedLocale::query()->where('active', true)
            ->orderByDesc('is_default')->orderBy('code')->get()
            ->map(static fn (ManagedLocale $language): stdClass => (object) $language->getRawOriginal());
    }

    public function requireAvailable(string $locale, bool $public = false): void
    {
        abort_unless(ManagedLocale::query()->whereKey($locale)
            ->when($public, static fn (Builder $query) => $query->where('active', true))->exists(), 404);
    }

    public function version(string $locale, ?int $number = null): array
    {
        $payload = $this->translationPayload($locale, $number);
        $payload['entries'] = (object) array_filter(
            (array) $payload['entries'],
            static fn (string|int $key): bool => ! self::namespaced($key),
            ARRAY_FILTER_USE_KEY,
        );

        return [
            ...$payload,
            'versions' => TranslationVersion::query()->where('locale', $locale)->latest('version')
                ->limit(100)->get(['version', 'actor_id', 'created_at'])
                ->map(static fn (TranslationVersion $version): stdClass => (object) $version->getRawOriginal()),
        ];
    }

    /** @param list<string>|null $groups */
    public function publishedVersion(string $locale, ?array $groups = null): array
    {
        $this->requireAvailable($locale, public: true);

        if ($groups !== null) {
            $payload = $this->groupedPayload($locale, $groups);
            if (in_array('icon_names', $groups, true)) {
                $payload['disabled_icons'] = LucideIconCatalog::disabledCodes();
            }

            return [...$payload, 'group_revisions' => $this->groupRevisions((array) $payload['entries'], $groups, $payload['plural_locales'])];
        }

        $payload = $this->translationPayload($locale);
        $payload['entries'] = (object) array_filter((array) $payload['entries'], self::validTranslationKey(...), ARRAY_FILTER_USE_KEY);

        return $payload;
    }

    /** Use the request's published Laravel translations and the same locale order as the Vue catalog. */
    public function pageLabels(string $group): array
    {
        $labels = [];
        $prefix = $group.'.';
        $default = $this->activeLanguages()->first()->code ?? null;
        foreach ($this->fallbacks(app()->getLocale(), $default) as $code) {
            $shipped = array_filter($this->ui->entries($code, includeIconNames: $group === 'icon_names'), static fn (string $key): bool => str_starts_with($key, $prefix), ARRAY_FILTER_USE_KEY);
            $published = Lang::get($group, locale: $code, fallback: false);
            $labels = array_replace($labels, $shipped, is_array($published) ? Arr::dot($published, $prefix) : []);
        }

        return $this->withApplicationName($labels);
    }

    /**
     * Published strings for server HTML. The portal name is filled in here, as the Vue catalog does on the client.
     *
     * @param  list<string>  $groups
     */
    public function publishedPageEntries(string $locale, array $groups): array
    {
        if ($this->activeLanguages()->isEmpty()) {
            return array_replace([], ...array_map($this->pageLabels(...), $groups));
        }

        return $this->withApplicationName((array) $this->publishedVersion($locale, $groups)['entries']);
    }

    private function withApplicationName(array $labels): array
    {
        return str_replace('{appName}', (string) config('app.name'), $labels);
    }

    /** @param list<string> $groups */
    private function groupedPayload(string $locale, array $groups): array
    {
        $fallbacks = $this->fallbacks($locale, ManagedLocale::query()->where('is_default', true)->value('code'));
        $versions = $this->latestVersions(collect($fallbacks), public: true);
        $catalogs = [];
        $publicKeys = [];
        foreach ($fallbacks as $code) {
            $catalogs[$code] = array_filter(
                $this->ui->entries($code, includeIconNames: in_array('icon_names', $groups, true)),
                static fn (string $key): bool => in_array(Str::before($key, '.'), $groups, true),
                ARRAY_FILTER_USE_KEY,
            );
            $publicKeys += $catalogs[$code];
        }

        $entries = [];
        $pluralLocales = [];
        foreach ($catalogs as $code => $catalog) {
            $overrides = EnumTranslationRegistry::canonicalizeLegacyOverrides(
                array_filter($this->entries($versions->get($code)), UiLanguageCatalog::translated(...)),
            );
            foreach (array_replace($catalog, array_intersect_key($overrides, $publicKeys)) as $key => $message) {
                $entries[$key] = $message;
                if ($code !== $locale && str_contains($message, ' | ') && preg_match('/\{(?:count|n)\}/', $message)) {
                    $pluralLocales[$key] = $code;
                } else {
                    unset($pluralLocales[$key]);
                }
            }
        }

        if (in_array('enums', $groups, true)) {
            foreach (EnumTranslationRegistry::publicLegacyAliases() as $legacy => $canonical) {
                if (isset($entries[$canonical])) {
                    $entries[$legacy] = $entries[$canonical];
                    if (isset($pluralLocales[$canonical])) {
                        $pluralLocales[$legacy] = $pluralLocales[$canonical];
                    }
                }
            }
        }

        return [
            'locale' => $locale, 'version' => $versions->get($locale)->version ?? 0,
            'groups' => $groups, 'entries' => (object) $entries, 'plural_locales' => $pluralLocales,
        ];
    }

    /** @return list<string> */
    public function fallbacks(string $locale, ?string $default = null, ?array $configured = null): array
    {
        $codes = ['en', config('app.fallback_locale'), $default];
        $configured ??= $this->configuredFallbacks ??= $this->activeLanguages()
            ->filter(static fn (stdClass $language): bool => isset($language->fallback_locale))
            ->pluck('fallback_locale', 'code')->all();
        $explicit = [];
        for ($entry = $locale; isset($configured[$entry]) && ! isset($explicit[$entry]); $entry = $configured[$entry]) {
            $explicit[$entry] = $configured[$entry];
        }
        $parent = '';
        foreach (explode('-', $locale) as $subtag) {
            $parent = $parent === '' ? $subtag : $parent.'-'.$subtag;
            $codes[] = $parent;
        }
        array_pop($codes);
        $codes = [...$codes, ...array_reverse(array_values($explicit)), $locale];

        // A selected locale takes precedence if it also appears as a configured fallback.
        return array_values(array_reverse(array_unique(array_reverse(array_filter($codes, 'is_string')))));
    }

    public function clearFallbackCache(): void
    {
        $this->configuredFallbacks = null;
        $this->activeLanguages = null;
    }

    /**
     * @param  list<string>  $locales
     * @return Collection<string, non-empty-array>
     */
    public function publicOverrides(array $locales): Collection
    {
        return $this->latestVersions(collect($locales), public: true)
            ->map(fn (stdClass $version): array => EnumTranslationRegistry::canonicalizeLegacyOverrides(
                array_filter($this->entries($version), static fn (string|int $key): bool => self::validTranslationKey($key, allowVendor: true), ARRAY_FILTER_USE_KEY),
            ))
            ->filter();
    }

    public function translatorFor(string $locale): Translator
    {
        $default = ManagedLocale::query()->where('is_default', true)->value('code');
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

    /** @param Collection<string, non-empty-array> $overrides */
    public function configureTranslator(Translator $translator, string $locale, ?string $default, Collection $overrides): void
    {
        $fallbacks = $this->fallbacks($locale, $default);
        $translator->determineLocalesUsing(fn (array $locales): array => array_reverse(
            ($locales[0] ?? $locale) === $locale ? $fallbacks : $this->fallbacks($locales[0], $default),
        ));

        app(PublishedTranslationLoader::class)->prime($fallbacks, $overrides);
    }

    private function translationPayload(string $locale, ?int $number = null): array
    {
        $version = $this->latest($locale, $number);
        abort_if($number !== null && $version === null, 404);

        return ['locale' => $locale, 'version' => $version->version ?? 0, 'entries' => (object) $this->entries($version)];
    }

    public function latest(string $locale, ?int $version = null): ?stdClass
    {
        $record = TranslationVersion::query()->where('locale', $locale)
            ->when($version, static fn (Builder $query) => $query->where('version', $version))
            ->latest('version')->first(['version', 'entries', 'created_at']);

        return $record === null ? null : (object) $record->getRawOriginal();
    }

    public function entries(?stdClass $version): array
    {
        return $version ? json_decode($version->entries, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function vendorOverrides(?stdClass $version): array
    {
        return array_filter(
            $this->entries($version),
            static fn (string|int $key): bool => self::namespaced($key) && self::validTranslationKey($key, allowVendor: true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private static function namespaced(string|int $key): bool
    {
        return is_string($key) && str_contains($key, '::');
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

        return [
            'locale' => $locale,
            'version' => $payload['version'],
            'groups' => $this->groupRevisions((array) $payload['entries'], $groups, $payload['plural_locales']),
        ];
    }

    /** @param array<string, string> $entries @param list<string> $groups @param array<string, string> $pluralLocales */
    private function groupRevisions(array $entries, array $groups, array $pluralLocales): array
    {
        $catalogs = array_fill_keys($groups, []);
        foreach ($entries as $key => $entry) {
            $catalogs[Str::before($key, '.')][$key] = $entry;
        }
        $versions = [];
        foreach ($catalogs as $group => $lines) {
            ksort($lines);
            $origins = array_intersect_key($pluralLocales, $lines);
            ksort($origins);
            $revision = $origins === [] ? $lines : [$lines, $origins];
            $versions[] = ['group' => $group, 'revision' => hash('sha256', json_encode($revision, JSON_THROW_ON_ERROR))];
        }

        return $versions;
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
            ?? ManagedLocale::query()->where('is_default', true)->value('code');
        $locales = $languages->pluck('code')->when($defaultLocale, fn (Collection $codes) => $codes->push($defaultLocale));
        $versions = $this->latestVersions($locales);
        $baseline = $this->baseline() + $this->entries($versions->get($defaultLocale));

        return $languages->map(function (stdClass $language) use ($baseline, $versions): array {
            $available = $this->ui->entries($language->code) + $this->installedEntries($language->code) + $this->entries($versions->get($language->code));

            return $this->coverageFor($language, $baseline, $available);
        });
    }

    /**
     * @param  Collection<int, string>  $locales
     * @return Collection<string, stdClass>
     */
    public function latestVersions(Collection $locales, bool $public = false): Collection
    {
        return TranslationVersion::query()->latestForLocales($locales->unique()->values()->all(), $public)
            ->get(['locale', 'version', 'entries'])
            ->map(static fn (TranslationVersion $version): stdClass => (object) $version->getRawOriginal())
            ->keyBy('locale');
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

        $entries = array_filter(Arr::dot($catalog), UiLanguageCatalog::translated(...));
        unset($entries['validation.custom.attribute-name.rule-name']);

        return $files instanceof FileLoader
            ? $entries + VendorTranslationCatalog::entries($files, $locale)
            : $entries;
    }

    private function coverageFor(stdClass $language, array $baseline, array $available): array
    {
        $missing = array_diff_key($baseline, $available);

        return [
            'code' => $language->code, 'name' => $language->name,
            'active' => (bool) $language->active, 'is_default' => (bool) $language->is_default,
            'native_name' => $language->native_name ?? null,
            'direction' => $language->direction ?? null,
            'fallback_locale' => $language->fallback_locale ?? null,
            'sort_order' => (int) ($language->sort_order ?? 0),
            'is_required' => (bool) ($language->is_required ?? false),
            'activated_at' => $language->activated_at ?? null,
            'labels' => isset($language->labels) ? json_decode($language->labels, true, flags: JSON_THROW_ON_ERROR) : [],
            'translation_percent' => round(100 * (1 - count($missing) / max(1, count($baseline))), 1),
            'missing' => array_keys($missing),
        ];
    }
}
