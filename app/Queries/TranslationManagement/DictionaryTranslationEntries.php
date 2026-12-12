<?php

namespace App\Queries\TranslationManagement;

use App\Data\TranslationManagement\DictionaryTranslationTarget;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use App\Queries\Geography\GeographicReferences;
use App\Queries\JobCategories\ReferenceEntries;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\DictionaryTranslationCatalog;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Pagination\LengthAwarePaginator;
use stdClass;

final readonly class DictionaryTranslationEntries
{
    private const PAGE_SIZE = 20;

    public function __construct(
        private DictionaryTranslationCatalog $catalog,
        private ReferenceEntries $references,
        private TranslationWrites $writes,
        private ManagedLanguage $languages,
    ) {}

    public function options(User $actor): array
    {
        $locales = ManagedLocale::query()->orderByDesc('is_default')->orderBy('sort_order')->orderBy('code')
            ->get(['code', 'name', 'native_name', 'is_default'])
            ->filter(static fn (ManagedLocale $locale): bool => TranslationAccess::allows($actor, $locale->code, TranslationDomain::Dictionaries->value))
            ->map(static fn (ManagedLocale $locale): stdClass => (object) $locale->getRawOriginal());

        return ['kinds' => $locales->isEmpty() ? [] : $this->catalog->groups(), 'locales' => $locales->values()->all()];
    }

    public function paginate(User $actor, string $kind, string $locale, ?string $search, int $page): LengthAwarePaginator
    {
        $this->authorizeLocale($actor, $locale);
        $entries = isset(GeographicReferences::KINDS[$kind])
            ? GeographicReferences::dictionaryPage($kind, $search, self::PAGE_SIZE, $page)
            : $this->references->paginate($kind, self::PAGE_SIZE, $page, includeInactive: true, search: $search,locale:$locale);
        $targets = $entries->getCollection()->keyBy('id')->map(fn ($record) => $this->catalog->targets($kind, $record));
        $keys = $targets->flatten(1)->map(static fn (DictionaryTranslationTarget $item): string => $item->key())->all();
        $latest = $this->writes->latestRevisions($locale, $keys);

        return $entries->through(static fn ($entry): array => [
            'record' => $entry,
            'fields' => array_map(static fn (DictionaryTranslationTarget $field) => $field->entry($locale, $latest->get($field->key())), $targets->get($entry->id)),
        ]);
    }

    public function history(User $actor, string $locale, string $kind, int $entry, DictionaryTranslationField $field, int $page): LengthAwarePaginator
    {
        $this->authorizeLocale($actor, $locale);
        $target = $this->catalog->get($kind, $entry, $field);

        return $this->writes->revisions($locale, $target->key())->with('author:id,name,role,is_admin,is_demo,avatar_asset_id')->latest('revision')->paginate(self::PAGE_SIZE, page: $page);
    }

    private function authorizeLocale(User $actor, string $locale): void
    {
        TranslationAccess::assert($actor, $locale, TranslationDomain::Dictionaries->value);
        $this->languages->requireAvailable($locale);
    }
}
