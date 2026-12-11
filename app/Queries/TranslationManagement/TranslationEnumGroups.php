<?php

namespace App\Queries\TranslationManagement;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;

final class TranslationEnumGroups
{
    public function __construct(
        private readonly EnumTranslationRegistry $registry,
        private readonly ManagedLanguage $languages,
        private readonly TranslationEntries $entries,
    ) {}

    /** @return list<array<string, mixed>> */
    public function index(User $actor, string $locale): array
    {
        $this->authorize($actor, $locale);
        $summaries = [];
        foreach ($this->registry->groupSummaries() as $group => $definition) {
            $summaries[] = ['group' => $group, ...$definition];
        }

        return $summaries;
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $locale, string $group): array
    {
        $this->authorize($actor, $locale);
        $definition = $this->registry->groupDetails($group);
        abort_if($definition === null, 404);
        $cases = $definition['cases'];
        $keys = array_values(array_filter([...array_column($cases, 'translation_key'), ...array_column($cases, 'description_key')]));
        $activeLocales = ManagedLocale::query()->where('active', true)->orderBy('code')->pluck('code')
            ->filter(fn (string $code): bool => TranslationAccess::allows($actor, $code, TranslationDomain::Enums->value));
        $records = $this->entries->byKeys($activeLocales->concat([$locale])->unique()->values(), $keys);

        $definition['cases'] = array_map(static function (array $case) use ($records, $activeLocales, $locale): array {
            $key = $case['translation_key'];
            $label = $records[$locale][$key] ?? null;
            $description = $records[$locale][$case['description_key'] ?? ''] ?? null;
            $missing = $activeLocales->reject(static function (string $code) use ($records, $key, $case): bool {
                if (! ($records[$code][$key] ?? null)?->countsAsTranslated()) {
                    return false;
                }

                return $case['description_key'] === null
                    || ($records[$code][$case['description_key']] ?? null)?->countsAsTranslated();
            });

            return [
                ...$case,
                'label' => $label?->publicText(),
                'description' => $description?->publicText(),
                'status' => ($label?->status() ?? TranslationStatus::Missing)->value,
                'missing_languages' => $missing->values()->all(),
                'translated_languages' => $activeLocales->count() - $missing->count(),
                'total_languages' => $activeLocales->count(),
            ];
        }, $cases);

        return ['group' => $group, ...$definition];
    }

    private function authorize(User $actor, string $locale): void
    {
        TranslationAccess::assert($actor, $locale, TranslationDomain::Enums->value);
        $this->languages->requireAvailable($locale);
    }
}
