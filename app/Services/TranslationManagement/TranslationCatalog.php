<?php

namespace App\Services\TranslationManagement;

use App\Data\TranslationManagement\TranslationKey;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\UiLanguageCatalog;
use JsonException;
use stdClass;

final class TranslationCatalog
{
    public function __construct(private readonly ManagedLanguage $languages, private readonly UiLanguageCatalog $ui) {}

    /** @return array<string, TranslationKey> */
    public function definitions(): array
    {
        return once(function (): array {
            $frontend = $this->ui->entries(TranslationKey::SOURCE_LOCALE);
            $backend = $this->languages->installedEntries(TranslationKey::SOURCE_LOCALE);
            $definitions = [];
            $baseline = EnumTranslationRegistry::canonicalizeLegacyOverrides($frontend + $backend);
            $usage = self::usageManifest();
            foreach ($baseline as $key => $value) {
                if (! ManagedLanguage::validTranslationKey($key, allowVendor: true) || ! is_string($value) || trim($value) === '') {
                    continue;
                }

                $group = self::groupOf($key);
                $domain = match ($group) {
                    TranslationDomain::Vendor->value => TranslationDomain::Vendor,
                    'enums' => TranslationDomain::Enums,
                    'validation', 'jobboard_validation', 'career_validation', 'recruitment_validation', 'admin_validation' => TranslationDomain::Validation,
                    'emails' => TranslationDomain::Emails,
                    'notifications' => TranslationDomain::Notifications,
                    'reports', 'documents', 'resumes' => TranslationDomain::Documents,
                    'seo' => TranslationDomain::Seo,
                    default => match (true) {
                        isset($frontend[$key], $backend[$key]) => TranslationDomain::Shared,
                        isset($frontend[$key]) => TranslationDomain::Frontend,
                        default => TranslationDomain::Backend,
                    },
                };
                $definitions[$key] = new TranslationKey($key, $group, $domain, $value, isset($frontend[$key]), self::safeLocations($usage[$key] ?? null));
            }
            ksort($definitions);

            return $definitions;
        });
    }

    public function definition(string $key): ?TranslationKey
    {
        return $this->definitions()[$key] ?? null;
    }

    public function usageAvailable(): bool
    {
        return self::usageManifest() !== null;
    }

    private static function usageManifest(): ?array
    {
        $path = config('translation-usage.path');

        return once(static function () use ($path): ?array {
            if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
                return null;
            }

            try {
                $data = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return null;
            }

            return ($data['schema'] ?? null) === 1 && is_array($data['references'] ?? null) ? $data['references'] : null;
        });
    }

    /** @return list<array{file: string, line: int, kind: string}> */
    private static function safeLocations(mixed $usage): array
    {
        $locations = [];
        foreach (is_array($usage) ? array_slice($usage, 0, 20) : [] as $entry) {
            $file = $entry['file'] ?? null;
            $line = $entry['line'] ?? null;
            $kind = $entry['kind'] ?? null;
            if (is_string($file) && strlen($file) <= 512
                && preg_match('~\A(?:app|routes|resources/(?:js|views))/[a-zA-Z0-9./_-]+\z~', $file)
                && array_intersect(['.', '..', ''], explode('/', $file)) === []
                && is_int($line) && $line > 0
                && in_array($kind, ['static', 'group', 'dynamic'], true)) {
                $locations[] = ['file' => $file, 'line' => $line, 'kind' => $kind];
            }
        }

        return $locations;
    }

    public static function groupOf(string $key): string
    {
        return str_contains($key, '::') ? TranslationDomain::Vendor->value : explode('.', $key, 2)[0];
    }

    /** @return array<string, string> */
    public function shipped(string $locale): array
    {
        return EnumTranslationRegistry::canonicalizeLegacyOverrides($this->languages->shippedEntries($locale));
    }

    /** @return array<string, string> */
    public function published(?stdClass $version): array
    {
        return EnumTranslationRegistry::canonicalizeLegacyOverrides(array_filter(
            $this->languages->entries($version),
            static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        ));
    }
}
