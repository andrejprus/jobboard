<?php

namespace App\Services\JobCategories;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Queries\Geography\GeographicReferences;
use App\Services\Localization\ManagedLanguage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Locale;

final class ReferenceCatalog
{
    public const KINDS = [
        'categories', 'subcategories', 'professions', 'positions', 'skills', 'skill_synonyms', 'industries',
        'countries', 'regions', 'cities', 'currencies', 'languages', 'language_levels',
        'education_levels', 'experience_levels', 'employment_types', 'work_formats', 'contract_types',
        'benefits', 'application_statuses', 'rejection_reasons', 'certifications',
        'benefit_categories', 'technology_categories', 'technologies', 'technology_specializations',
        'legal_forms', 'business_models', 'ownership_types', 'culture_attributes', 'workplace_facilities',
        'social_platforms', 'department_templates', 'hiring_stage_templates', 'company_certification_types',
    ];

    public const READ_ONLY_KINDS = ['countries', 'regions', 'cities', 'skill_synonyms', 'application_statuses'];

    private const TAXONOMY_ICONS = [
        'categories' => 'tabler:category',
        'subcategories' => 'tabler:sitemap',
        'professions' => 'tabler:briefcase',
        'positions' => 'tabler:id-badge-2',
        'industries' => 'tabler:building-factory-2',
        'benefits' => 'tabler:gift',
        'benefit_categories' => 'tabler:gift',
        'technology_categories' => 'tabler:tools',
        'technologies' => 'tabler:tools',
        'technology_specializations' => 'tabler:tool',
        'legal_forms' => 'tabler:building-bank',
        'business_models' => 'tabler:briefcase',
        'ownership_types' => 'tabler:building',
        'culture_attributes' => 'tabler:users-group',
        'workplace_facilities' => 'tabler:armchair',
        'social_platforms' => 'tabler:world',
        'department_templates' => 'tabler:sitemap',
        'hiring_stage_templates' => 'tabler:list-check',
        'company_certification_types' => 'tabler:certificate',
    ];

    public const ICON_COLUMNS = [
        'icon_code', 'default_icon_code', 'parent_icon_code', 'parent_default_icon_code',
        'grandparent_icon_code', 'grandparent_default_icon_code', 'root_icon_code', 'root_default_icon_code',
        'parent_kind', 'grandparent_icon_kind', 'root_icon_kind',
    ];

    private const NATIVE = [
        'categories' => Category::class,
        'skills' => Skill::class,
        'employment_types' => JobType::class,
    ];

    /** @return Builder<*> */
    public function entries(string $kind, bool $includeInactive = false, ?int $occupationParent = null): Builder
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);

        if (isset(GeographicReferences::KINDS[$kind])) {
            return GeographicReferences::entries($kind, $includeInactive);
        }
        if ($kind === 'skill_synonyms') {
            return SkillSynonym::query()->with('skill.referenceEntry')
                ->when(! $includeInactive, fn (Builder $synonyms) => $synonyms->whereHas('skill',
                    fn (Builder $skills) => $skills->visibleForDiscovery()))
                ->orderBy('name')->orderBy('id');
        }

        $model = self::NATIVE[$kind] ?? null;
        if ($model !== null) {
            return $model::query()->with('referenceEntry.parent.parent.parent')
                ->when(! $includeInactive, fn (Builder $entries) => $entries->visibleForDiscovery())
                ->withAggregate(['referenceEntry as reference_priority' => fn (Builder $reference) => $reference->where('sort_order', '>', 0)], 'sort_order')
                ->orderBy('reference_priority')->orderBy('name')->orderBy('id');
        }

        return ReferenceEntry::query()->with('parent.parent.parent')
            ->when($kind === 'industries', fn (Builder $industries) => $industries
                ->withExists(['sourceRecords as follows_economic_classification' => fn (Builder $source) => $source->where('source', 'nace-2-1')])
                ->orderBy('follows_economic_classification'))
            ->when($occupationParent === null, fn (Builder $entries) => $entries->where('kind', $kind),
                fn (Builder $entries) => $entries->specializesOccupation($occupationParent))
            ->when(! $includeInactive, fn (Builder $entries) => $entries->where('active', true)->withoutInactiveAncestors()
                ->when($kind === 'legal_forms', fn (Builder $legal) => $legal->whereRelation('country', 'is_active', true)))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    public static function present(Model $entry, string $kind, ?int $occupationParent = null): object
    {
        if ($entry instanceof City || $entry instanceof Country || $entry instanceof Region) {
            return GeographicReferences::present($entry);
        }
        if ($entry instanceof SkillSynonym) {
            return (object) [
                'id' => $entry->id, 'registry_id' => null, 'code' => 'synonym-'.$entry->id, 'name' => $entry->name,
                'parent_id' => $entry->skill_id, 'parent_kind' => 'skills', 'parent_name' => $entry->skill->name,
                'active' => $entry->skill->referenceEntry?->active ?? true, 'sort_order' => 0,
                'created_at' => $entry->getRawOriginal('created_at'), 'updated_at' => $entry->getRawOriginal('updated_at'),
                'description' => null,
            ];
        }
        $reference = $entry instanceof ReferenceEntry ? $entry : $entry->getRelation('referenceEntry');
        $parent = $reference?->getRelation('parent');

        return (object) [
            'id' => $entry->getKey(), 'registry_id' => $reference?->id, 'name' => $entry->name,
            'code' => $reference?->code ?? ($entry instanceof Skill ? (string) $entry->id : $entry->slug),
            'labels' => $reference?->labels, 'description_labels' => $reference?->description_labels,
            'description' => $reference?->description, 'description_document' => $reference?->description_document,
            'active' => $reference?->active ?? true, 'sort_order' => $reference?->sort_order ?? 0,
            'created_at' => $entry->getRawOriginal('created_at'),
            'updated_at' => $reference?->getRawOriginal('updated_at') ?? $entry->getRawOriginal('updated_at'),
            'parent_id' => $occupationParent ?? $reference?->parent_id,
            'country_id' => $reference?->country_id,
            'parent_kind' => $occupationParent === null ? $parent?->kind : 'professions',
            'parent_name' => $parent?->name,
            'icon_code' => $reference?->icon_code,
            'default_icon_code' => $reference === null ? self::TAXONOMY_ICONS[$kind] ?? null : self::defaultIcon($reference, $kind),
        ];
    }

    public static function initializeCategoryIcons(): void
    {
        foreach (require database_path('data/icons/reference-categories.php') as $code => $icon) {
            ReferenceEntry::withoutTimestamps(fn () => ReferenceEntry::query()->where('kind', 'categories')->where('code', $code)
                ->whereNull('default_icon_code')->update(['default_icon_code' => $icon]));
        }
    }

    public static function supportsIcons(?string $kind): bool
    {
        return isset(self::TAXONOMY_ICONS[$kind ?? '']);
    }

    public static function icon(object $entry, ?string $kind): ?string
    {
        return $entry->icon_code ?? self::defaultIcon($entry, $kind);
    }

    public static function defaultIcon(object $entry, ?string $kind): ?string
    {
        if ($entry instanceof ReferenceEntry && $entry->relationLoaded('parent')) {
            $parent = $entry->getRelation('parent');
            $grandparent = $parent?->relationLoaded('parent') ? $parent->getRelation('parent') : null;
            $root = $grandparent?->relationLoaded('parent') ? $grandparent->getRelation('parent') : null;

            return $entry->default_icon_code
                ?? $parent?->icon_code ?? $parent?->default_icon_code
                ?? $grandparent?->icon_code ?? $grandparent?->default_icon_code
                ?? $root?->icon_code ?? $root?->default_icon_code
                ?? self::TAXONOMY_ICONS[$root?->kind ?? $grandparent?->kind ?? $parent?->kind ?? $kind ?? ''] ?? null;
        }

        $fallbackKind = $entry->root_icon_kind ?? $entry->grandparent_icon_kind ?? $entry->parent_kind ?? $kind;

        return $entry->default_icon_code
            ?? $entry->parent_icon_code ?? $entry->parent_default_icon_code
            ?? $entry->grandparent_icon_code ?? $entry->grandparent_default_icon_code
            ?? $entry->root_icon_code ?? $entry->root_default_icon_code
            ?? self::TAXONOMY_ICONS[$fallbackKind ?? ''] ?? null;
    }

    public static function label(object $entry, ?string $locale, ?string $fallbackLocale = null, ?string $kind = null, ?string $fallbackName = null): string
    {
        $translation = self::localized($entry->labels ?? null, $locale, $fallbackLocale);
        if ($translation !== null) {
            return $translation;
        }
        if ($kind === 'language_levels' && $entry->code === 'native' && $entry->name === 'Native') {
            return __('enums.language_proficiency.native.label', [], $locale);
        }
        if ($kind === 'languages' && class_exists(Locale::class)) {
            $display = Locale::getDisplayName($entry->code, $locale);
            if (is_string($display) && $display !== '' && $display !== $entry->code) {
                return $display;
            }
        }

        return $fallbackName ?? $entry->name;
    }

    public static function description(object $entry, ?string $locale, ?string $fallbackLocale = null): ?string
    {
        return self::localized($entry->description_labels ?? null, $locale, $fallbackLocale) ?? ($entry->description ?? null);
    }

    public static function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->toISOString();
    }

    public function find(string $kind, int $id): object
    {
        return self::present($this->entries($kind, includeInactive: true)->findOrFail($id), $kind);
    }

    /** @param Collection<int, object> $entries */
    public function loadSkillSynonyms(Collection $entries): void
    {
        if ($entries->isEmpty()) {
            return;
        }

        $synonyms = SkillSynonym::query()->whereIn('skill_id', $entries->pluck('id'))
            ->orderBy('normalized_name')->get(['skill_id', 'name'])->groupBy('skill_id');
        foreach ($entries as $entry) {
            $entry->synonyms = $synonyms->get($entry->id)?->pluck('name')->all() ?? [];
        }
    }

    public function write(string $kind, ?int $id, array $data): object
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);
        abort_if(in_array($kind, self::READ_ONLY_KINDS, true), 405);
        $record = $id === null ? null : $this->find($kind, $id);
        $nativeModel = self::NATIVE[$kind] ?? null;
        $code = $record?->code ?? ($data['code'] ?? Str::slug($data['name']));
        $name = $data['name'] ?? $record->name;

        if ($code === '' || strlen($code) > 80) {
            throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_code')]]);
        }

        if ($id === null && ReferenceEntry::query()->where(['kind' => $kind, 'code' => $code])->exists()) {
            throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_duplicate')]]);
        }

        $parent = array_key_exists('parent_id', $data) ? $data['parent_id'] : $record?->parent_id;
        $this->validateParent($kind, $parent, $record?->registry_id);

        $nativeId = null;
        if ($nativeModel !== null) {
            $native = $id === null ? new $nativeModel : $nativeModel::findOrFail($id);
            if ($id === null && $kind !== 'skills') {
                if ($nativeModel::query()->where('slug', $code)->exists()) {
                    throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_duplicate')]]);
                }
                $native->slug = $code;
            }
            if ($kind === 'skills' && $nativeModel::query()->where('name', $name)->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(['name' => [__('jobboard_validation.skill_duplicate')]]);
            }

            $native->name = $name;
            $native->save();
            $nativeId = $native->id;
        }

        $attributes = [
            'kind' => $kind, 'code' => $code, 'native_id' => $nativeId, 'name' => $name, 'parent_id' => $parent,
            'labels' => isset($data['labels']) ? json_encode($data['labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : ($record?->labels ?? '{}'),
            'description_labels' => isset($data['description_labels'])
                ? json_encode($data['description_labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : ($record?->description_labels ?? '{}'),
            'description' => array_key_exists('description', $data) ? $data['description'] : $record?->description,
            'sort_order' => $data['sort_order'] ?? $record?->sort_order ?? 0,
            'active' => $data['active'] ?? $record?->active ?? true,
            'updated_at' => now(),
        ];
        if ($kind === 'legal_forms') {
            $attributes['country_id'] = $data['country_id'] ?? $record?->country_id;
        }
        if (array_key_exists('description_document', $data)) {
            $attributes['description_document'] = $data['description_document'] === null ? null
                : json_encode($data['description_document'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('icon_code', $data)) {
            $attributes['icon_code'] = $data['icon_code'];
        }

        $registryEntry = $record?->registry_id ? ReferenceEntry::query()->findOrFail($record->registry_id) : new ReferenceEntry;
        $registryEntry->forceFill($attributes)->save();

        $entry = $this->find($kind, $nativeId ?? $registryEntry->getKey());

        if ($kind === 'skills') {
            if (array_key_exists('synonyms', $data)) {
                $this->replaceSkillSynonyms($entry->id, $data['synonyms']);
            }
            $this->loadSkillSynonyms(collect([$entry]));
        }

        return $entry;
    }

    private static function localized(array|string|null $json, ?string $locale, ?string $fallbackLocale): ?string
    {
        if ($json === null || $json === '{}') {
            return null;
        }

        $translations = is_array($json) ? $json : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($translations)) {
            return null;
        }

        $translations = array_change_key_case($translations);
        $locale = str_replace('_', '-', $locale ?? $fallbackLocale ?? 'en');
        foreach (array_reverse(app(ManagedLanguage::class)->fallbacks($locale, $fallbackLocale)) as $candidate) {
            $value = $translations[strtolower($candidate)] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }

    /** @param list<string> $names */
    private function replaceSkillSynonyms(int $skillId, array $names): void
    {
        $keyed = array_combine(array_map(SkillSynonym::normalize(...), $names), $names);
        SkillSynonym::query()->where('skill_id', $skillId)->whereNotIn('normalized_name', array_keys($keyed))->delete();
        $rows = [];
        foreach ($keyed as $normalized => $name) {
            $rows[] = ['skill_id' => $skillId, 'normalized_name' => (string) $normalized, 'name' => $name];
        }
        if ($rows !== []) {
            SkillSynonym::query()->upsert($rows, ['skill_id', 'normalized_name'], ['name']);
        }
    }

    private function validateParent(string $kind, ?int $parent, ?int $entry): void
    {
        if ($parent === null) {
            if (in_array($kind, ['technologies', 'technology_specializations'], true)) {
                throw ValidationException::withMessages(['parent_id' => [__('jobboard_validation.reference_parent')]]);
            }

            return;
        }

        $allowedParents = match ($kind) {
            'subcategories' => ['categories'],
            'professions' => ['categories', 'subcategories'],
            'positions' => ['categories', 'subcategories', 'professions'],
            'industries' => ['industries'],
            'benefits' => ['benefit_categories'],
            'technologies' => ['technology_categories'],
            'technology_specializations' => ['technologies'],
            default => [],
        };

        if (! ReferenceEntry::query()->whereKey($parent)->whereIn('kind', $allowedParents)->exists()) {
            throw ValidationException::withMessages(['parent_id' => [__('jobboard_validation.reference_parent')]]);
        }
        if ($kind === 'industries') {
            $seen = $entry === null ? [] : [$entry => true];
            while ($parent !== null) {
                if (isset($seen[$parent])) {
                    throw ValidationException::withMessages(['parent_id' => [__('jobboard_validation.reference_parent')]]);
                }
                $seen[$parent] = true;
                $parent = ReferenceEntry::query()->whereKey($parent)->value('parent_id');
            }
        }
    }
}
