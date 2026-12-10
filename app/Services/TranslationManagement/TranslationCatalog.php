<?php

namespace App\Services\TranslationManagement;

use App\Data\TranslationManagement\TranslationKey;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\UiLanguageCatalog;

final class TranslationCatalog
{
    public function __construct(private readonly ManagedLanguage $languages, private readonly UiLanguageCatalog $ui) {}

    /** @return array<string, TranslationKey> */
    public function definitions(): array
    {
        return once(function (): array {
            $frontend = $this->ui->entries('en');
            $definitions = [];
            foreach ($this->languages->baseline() as $key => $value) {
                if (! ManagedLanguage::validTranslationKey($key) || ! is_string($value) || trim($value) === '') {
                    continue;
                }

                $group = explode('.', $key, 2)[0];
                $domain = match ($group) {
                    'enums' => TranslationDomain::Enums,
                    'validation', 'jobboard_validation', 'career_validation', 'recruitment_validation', 'admin_validation' => TranslationDomain::Validation,
                    'emails' => TranslationDomain::Emails,
                    'notifications' => TranslationDomain::Notifications,
                    'reports', 'documents', 'resumes' => TranslationDomain::Documents,
                    'seo' => TranslationDomain::Seo,
                    default => isset($frontend[$key]) ? TranslationDomain::Frontend : TranslationDomain::Backend,
                };
                $definitions[$key] = new TranslationKey($key, $group, $domain, $value);
            }
            ksort($definitions);

            return $definitions;
        });
    }

    public function definition(string $key): ?TranslationKey
    {
        return $this->definitions()[$key] ?? null;
    }

    /** @return array<string, string> */
    public function shipped(string $locale): array
    {
        return $this->languages->shippedEntries($locale);
    }
}
