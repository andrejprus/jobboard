<?php

namespace App\Services\JobCategories;

use App\Models\Localization\ManagedLocale;
use App\Services\Localization\ManagedLanguage;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * @phpstan-type Row array{code:string,parent:?string,labels:array<string,string>,hint:?string}
 */
final class LpkDataset
{
    public const SOURCE = 'jobboard_lpk_2023';

    private const SECTIONS = ['categories' => 'categories', 'subcategories' => 'subcategories', 'occupations' => 'professions'];

    /** @var array<string, array<int|string, Row>> */
    public array $rows = [];

    /** @var list<string> */
    public array $issues = [];

    /** @var array<string, list<string>> */
    public array $identical = [];

    /** @var array<int|string, string> */
    private array $kinds = [];

    /** @return list<string> */
    public static function locales(): array
    {
        $languages = array_keys(SystemSeedCatalog::languages()['locales']);
        $registered = ManagedLocale::query()->orderBy('code')->pluck('code')->all();

        return array_values(array_unique([...$languages, ...$registered]));
    }

    /** @param list<string> $locales */
    public static function read(array $locales): self
    {
        $directory = database_path('data/occupations/lpk');
        $source = json_decode(File::get($directory.'/catalog.json'), true, flags: JSON_THROW_ON_ERROR);
        self::validate($source);
        $dataset = new self;
        foreach (self::SECTIONS as $section => $kind) {
            foreach ($source[$section] as $entry) {
                $code = $entry['key'] ?? $entry['code'];
                $dataset->kinds[$code] = $kind;
                $dataset->rows[$kind][$code] = [
                    'code' => $code,
                    'parent' => $entry['category_key'] ?? $entry['subcategory_code'] ?? null,
                    'labels' => $entry['labels'],
                    'hint' => $entry['hint_ru_latn'] ?? null,
                ];
            }
        }
        foreach ($locales as $locale) {
            if ($locale === 'lt') {
                continue;
            }
            if (! preg_match('/\A'.ManagedLanguage::CODE.'\z/', $locale)) {
                throw new RuntimeException("LPK: locale [$locale]");
            }
            $path = $directory.'/'.$locale.'.tsv';
            $lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [];
            array_push($dataset->issues, ...$dataset->readTranslations($locale, $lines ?: []));
        }

        return $dataset;
    }

    public static function validate(array $source): void
    {
        $meta = $source['meta'] ?? [];
        if (($meta['schema_version'] ?? null) !== 1 || ($meta['catalog'] ?? null) !== self::SOURCE
            || ($meta['navigation_levels'] ?? null) !== 2 || ($meta['classification'] ?? null) !== 'LPK 2023') {
            throw new RuntimeException('LPK: schema_version/catalog/navigation_levels');
        }
        $seen = [];
        $children = [];
        $minimum = ['categories' => 44, 'subcategories' => 436, 'occupations' => 2608];
        foreach (self::SECTIONS as $section => $kind) {
            $entries = $source[$section] ?? null;
            if (! is_array($entries) || ! array_is_list($entries) || count($entries) !== ($meta['counts'][$section] ?? null)
                || count($entries) < $minimum[$section]) {
                throw new RuntimeException("LPK: counts.$section");
            }
            foreach ($entries as $index => $entry) {
                $code = $section === 'categories' ? ($entry['key'] ?? null) : ($entry['code'] ?? null);
                $pattern = match ($section) {
                    'categories' => '/\A[a-z][a-z0-9_]{0,39}\z/',
                    'subcategories' => '/\A[0-9]{4}\z/',
                    default => '/\A[0-9]{6}\z/',
                };
                if (! is_string($code) || ! preg_match($pattern, $code) || isset($seen[$code])) {
                    throw new RuntimeException("LPK: $section.$index.code [".json_encode($code).']');
                }
                $allowed = match ($section) {
                    'categories' => ['key', 'labels', 'hint_ru_latn'],
                    'subcategories' => ['code', 'labels', 'category_key', 'hint_ru_latn'],
                    default => ['code', 'labels', 'subcategory_code'],
                };
                if (array_diff(array_keys($entry), $allowed) || ! self::valid($entry['labels']['lt'] ?? null)
                    || ($section === 'categories' && ! self::valid($entry['labels']['en'] ?? null))
                    || ($section !== 'occupations' && ! self::valid($entry['hint_ru_latn'] ?? null))) {
                    throw new RuntimeException("LPK: $section.$code.labels");
                }
                if ($section !== 'categories') {
                    $parent = $entry[$section === 'subcategories' ? 'category_key' : 'subcategory_code'] ?? null;
                    $parentKind = $section === 'subcategories' ? 'categories' : 'subcategories';
                    if (! is_string($parent) || ($seen[$parent] ?? null) !== $parentKind
                        || ($section === 'occupations' && substr($code, 0, 4) !== $parent)) {
                        throw new RuntimeException("LPK: $section.$code.parent");
                    }
                    $children[$parent] = true;
                }
                $seen[$code] = $kind;
            }
        }
        $without = array_values(array_diff(array_column($source['subcategories'], 'code'), array_keys($children)));
        $expected = $meta['subcategories_without_occupations'] ?? [];
        sort($without, SORT_STRING);
        sort($expected, SORT_STRING);
        if ($without !== $expected) {
            throw new RuntimeException('LPK: subcategories_without_occupations '.implode(',', $without));
        }
    }

    /** @param array<int,string> $lines
     * @return list<string>
     */
    public function readTranslations(string $locale, array $lines): array
    {
        $issues = $seen = $same = [];
        $script = self::script($locale);
        $duplicates = [];
        foreach ($lines as $index => $line) {
            $parts = explode("\t", $line);
            $code = $parts[0];
            $label = $parts[1] ?? '';
            $kind = $this->kinds[$code] ?? null;
            if ($kind === null) {
                $issues[] = $locale.':extra:'.(preg_match('/\A[a-z0-9_]+\z/', $code) ? $code : '#'.($index + 1));

                continue;
            }
            if (isset($seen[$code])) {
                $issues[] = $locale.':duplicate:'.$code;

                continue;
            }
            $seen[$code] = true;
            $row = $this->rows[$kind][$code];
            if (count($parts) !== 2 || ! self::validForScript($label, $script)
                || ($locale === 'en' && $kind === 'categories' && $label !== $row['labels']['en'])) {
                $issues[] = $locale.':invalid:'.$code;

                continue;
            }
            $identity = mb_strtolower($label);
            if ($identity === mb_strtolower($row['labels']['lt'])) {
                $same[] = $code;
            }
            $duplicates[$identity][] = $code;
            $this->rows[$kind][$code]['labels'][$locale] = $label;
        }
        $this->identical[$locale] = $same;
        if (count($same) > count($this->kinds) * 0.05) {
            $issues[] = $locale.':copied:'.implode(',', $same);
        }
        foreach ($duplicates as $codes) {
            if (count($codes) > 3) {
                $issues[] = $locale.':repeated:'.implode(',', $codes);
            }
        }
        foreach ($this->identical as $other => $_) {
            if ($other === $locale || count($seen) < count($this->kinds)) {
                continue;
            }
            $copied = [];
            foreach ($this->rows as $rows) {
                foreach ($rows as $row) {
                    if (isset($row['labels'][$locale]) && $row['labels'][$locale] === ($row['labels'][$other] ?? null)) {
                        $copied[] = $row['code'];
                    }
                }
            }
            if (count($copied) > count($this->kinds) * 0.8 && explode('-', $other)[0] !== explode('-', $locale)[0]) {
                $issues[] = $locale.':copied:'.$other;
            }
        }
        foreach (array_diff_key($this->kinds, $seen) as $code => $kind) {
            $issues[] = $locale.':missing:'.$code;
        }

        return $issues;
    }

    public static function script(string $locale): ?string
    {
        $languages = SystemSeedCatalog::languages()['locales'];
        $name = $languages[$locale] ?? $languages[explode('-', $locale)[0]] ?? '';
        if (preg_match('/\p{Cyrillic}/u', $name)) {
            return 'Cyrillic';
        }

        return preg_match('/\p{Latin}/u', $name) ? 'Latin' : null;
    }

    public static function validForScript(mixed $label, ?string $script): bool
    {
        return self::valid($label)
            && ($script === null || preg_match('/\p{'.$script.'}/u', $label))
            && ($script !== 'Latin' || ! preg_match('/\p{Cyrillic}/u', $label));
    }

    public static function valid(mixed $label): bool
    {
        return is_string($label) && mb_check_encoding($label, 'UTF-8') && $label === trim($label)
            && substr_count($label, '(') === substr_count($label, ')')
            && ! preg_match('/[–—\-:;,\x{002F}&(\[]\z/u', $label)
            && mb_strlen($label) <= 256 && preg_match('/\p{L}/u', $label)
            && ! preg_match('/[\x00-\x1f�]|\?{2}|…|\.\.\.|\b(?:TODO|TBD|FIXME|placeholder|null|undefined)\b|^(?:job_\w+\.|lpk_)/iu', $label);
    }

    public function counts(): array
    {
        return array_map(count(...), $this->rows);
    }
}
