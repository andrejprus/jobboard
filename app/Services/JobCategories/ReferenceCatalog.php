<?php

namespace App\Services\JobCategories;

use App\Enums\JobCategories\ReferenceKind;
use App\Exceptions\ApiProblem;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\OccupationMerge;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Queries\Geography\GeographicReferences;
use App\Services\Localization\ManagedLanguage;
use App\Support\Geography\GeographyNames;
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
        'categories', 'subcategories', 'professions', 'positions', 'skills', 'skill_groups', 'isco_groups', 'skill_synonyms', 'industries',
        'countries', 'regions', 'cities', 'currencies', 'languages', 'language_levels',
        'education_levels', 'experience_levels', 'employment_types', 'work_formats', 'contract_types',
        'benefits', 'application_statuses', 'rejection_reasons', 'certifications',
        'benefit_categories', 'technology_categories', 'technologies', 'technology_specializations',
        'legal_forms', 'business_models', 'ownership_types', 'culture_attributes', 'workplace_facilities',
        'social_platforms', 'department_templates', 'hiring_stage_templates', 'company_certification_types',
    ];

    public const READ_ONLY_KINDS = ['countries', 'regions', 'cities', 'skill_synonyms', 'application_statuses'];

    private const TAXONOMY_ICONS = [
        'categories' => 'lucide:layout-grid',
        'subcategories' => 'lucide:network',
        'professions' => 'lucide:briefcase-business',
        'positions' => 'lucide:id-card',
        'skills' => 'lucide:wrench',
        'skill_groups' => 'lucide:network',
        'isco_groups' => 'lucide:folders',
        'certifications' => 'lucide:award',
        'industries' => 'lucide:factory',
        'benefits' => 'lucide:gift',
        'benefit_categories' => 'lucide:gift',
        'technology_categories' => 'lucide:wrench',
        'technologies' => 'lucide:wrench',
        'technology_specializations' => 'lucide:wrench',
        'legal_forms' => 'lucide:landmark',
        'business_models' => 'lucide:briefcase-business',
        'ownership_types' => 'lucide:building',
        'culture_attributes' => 'lucide:user-group',
        'workplace_facilities' => 'lucide:armchair',
        'social_platforms' => 'lucide:globe',
        'department_templates' => 'lucide:network',
        'hiring_stage_templates' => 'lucide:list-checks',
        'company_certification_types' => 'lucide:certificate',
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
            return $model::query()->with(['referenceEntry' => static fn ($entries) => $entries->with('parent.parent.parent')
                ->when($kind === 'categories', static fn ($categories) => $categories->withExists([
                    'sourceRecords as lpk' => static fn (Builder $source) => $source->where('source', LpkDataset::SOURCE),
                ]))])
                ->when(! $includeInactive, fn (Builder $entries) => $entries->visibleForDiscovery())
                ->withAggregate(['referenceEntry as reference_priority' => fn (Builder $reference) => $reference->where('sort_order', '>', 0)], 'sort_order')
                ->orderBy('reference_priority')->orderBy('name')->orderBy('id');
        }

        return self::registryEntries($kind, $includeInactive, $occupationParent);
    }

    /** @return Builder<ReferenceEntry> */
    public function publicProfessions(): Builder
    {
        return self::registryEntries('professions', false, null);
    }

    /** @return Builder<ReferenceEntry> */
    private static function registryEntries(string $kind, bool $includeInactive, ?int $occupationParent): Builder
    {
        return ReferenceEntry::query()->with('parent.parent.parent')
            ->when(in_array($kind, ['subcategories', 'professions'], true), fn (Builder $records) => $records
                ->withExists(['sourceRecords as lpk' => static fn (Builder $source) => $source->where('source', LpkDataset::SOURCE)]))
            ->when($kind === 'industries', fn (Builder $industries) => $industries
                ->withExists(['sourceRecords as follows_economic_classification' => fn (Builder $source) => $source->where('source', 'nace-2-1')])
                ->orderBy('follows_economic_classification'))
            ->when($occupationParent === null, fn (Builder $entries) => $entries->where('kind', $kind),
                fn (Builder $entries) => $entries->specializesOccupation($occupationParent))
            ->when(! $includeInactive, fn (Builder $entries) => $entries->where('active', true)->withoutInactiveAncestors()
                ->when($kind === 'legal_forms', fn (Builder $legal) => $legal->whereRelation('country', 'is_active', true)))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    public static function present(Model $entry, string $kind, ?int $occupationParent = null, ?string $locale = null): \stdClass
    {
        if ($entry instanceof City || $entry instanceof Country || $entry instanceof Region) {
            return GeographicReferences::present($entry);
        }
        if ($entry instanceof SkillSynonym) {
            return (object) [
                'id' => $entry->id, 'registry_id' => null, 'code' => 'synonym-'.$entry->id, 'name' => $entry->name,
                'parent_id' => $entry->skill_id, 'parent_kind' => 'skills', 'parent_name' => $entry->skill->name,
                'active' => $entry->skill->referenceEntry->active ?? true, 'sort_order' => 0,
                'created_at' => $entry->getRawOriginal('created_at'), 'updated_at' => $entry->getRawOriginal('updated_at'),
                'description' => null,
            ];
        }
        $reference = $entry instanceof ReferenceEntry ? $entry : $entry->getRelation('referenceEntry');
        $parent = $reference?->getRelation('parent');
        $subcategory = $kind === 'subcategories' ? $reference : ($kind === 'professions' && $parent?->kind === 'subcategories' ? $parent : null);
        $category = $subcategory?->getRelation('parent') ?? ($kind === 'professions' && $parent?->kind === 'categories' ? $parent : null);

        return (object) [
            'id' => $entry->getKey(), 'registry_id' => $reference?->id, 'name' => $entry->getAttribute('name'),
            'code' => $reference->code ?? ($entry instanceof Skill ? (string) $entry->id : $entry->getAttribute('slug')),
            'labels' => $reference?->labels, 'description_labels' => $reference?->description_labels,
            'description' => $reference?->description, 'description_document' => $reference?->description_document,
            'active' => $reference->active ?? true, 'sort_order' => $reference->sort_order ?? 0,
            'created_at' => $entry->getRawOriginal('created_at'),
            'updated_at' => $reference?->getRawOriginal('updated_at') ?? $entry->getRawOriginal('updated_at'),
            'parent_id' => $occupationParent ?? $reference?->parent_id,
            'country_id' => $reference?->country_id,
            'category_id' => $category?->native_id,
            'category_key' => $category?->code,
            'subcategory_id' => $subcategory?->id,
            'subcategory_code' => $subcategory?->code,
            'lpk' => (bool) ($reference->lpk ?? false),
            'sodra_k6' => $kind === 'professions' && ($reference->lpk ?? false) ? LpkCode::k6($reference->code) : null,
            'parent_kind' => $occupationParent === null ? $parent?->kind : 'professions',
            'parent_name' => $parent ? self::label($parent, $locale ?? app()->getLocale()) : null,
            'icon_code' => $reference?->icon_code,
            'default_icon_code' => $reference === null ? self::TAXONOMY_ICONS[$kind] ?? null : self::defaultIcon($reference, $kind),
        ];
    }

    public static function initializeCategoryIcons(): void
    {
        $defaults = require database_path('data/icons/reference-categories.php');
        $entries = ReferenceEntry::query()->where('kind', ReferenceKind::Categories)
            ->whereIn('code', array_keys($defaults))
            ->where(fn (Builder $query) => $query->whereNull('default_icon_code')
                ->orWhereLike('default_icon_code', 'tabler:%'))
            ->get();

        // Both existing and incoming rows have the same complete column set.
        // On conflict only the system default may change. The editor owns icon_code.
        foreach ($entries->chunk(80) as $batch) {
            $rows = $batch->map(static fn (ReferenceEntry $entry): array => [
                ...$entry->getAttributes(), 'default_icon_code' => $defaults[$entry->code],
            ])->all();
            ReferenceEntry::withoutTimestamps(static fn () => ReferenceEntry::query()
                ->upsert($rows, ['id'], ['default_icon_code']));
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
                ?? $parent->icon_code ?? $parent->default_icon_code
                ?? $grandparent->icon_code ?? $grandparent->default_icon_code
                ?? $root->icon_code ?? $root->default_icon_code
                ?? self::TAXONOMY_ICONS[$root->kind ?? $grandparent->kind ?? $parent->kind ?? $kind ?? ''] ?? null;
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
        if ($entry instanceof Region || $kind === 'regions') {
            return GeographyNames::regionLabel($entry, $locale ?? app()->getLocale());
        }
        $translation = self::localized($entry->labels ?? null, $locale, $fallbackLocale);
        if ($translation !== null) {
            return $translation;
        }
        if ($kind === 'language_levels' && $entry->code === 'native' && $entry->name === 'Native') {
            return __('enums.language_proficiency.native.label', [], $locale);
        }
        if ($kind === 'languages' && class_exists(Locale::class)) {
            $display = Locale::getDisplayName($entry->code, $locale);
            if (is_string($display) && $display !== $entry->code) {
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

    /** @param Collection<int, covariant object> $entries */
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
        if ($kind === 'professions' && $id !== null && OccupationMerge::query()->whereKey($id)->exists()) {
            throw ApiProblem::translated(409, 'api_errors.conflict', code: 'occupation_merged');
        }
        $record = $id === null ? null : $this->find($kind, $id);
        $nativeModel = self::NATIVE[$kind] ?? null;
        $code = $record->code ?? ($data['code'] ?? Str::slug($data['name']));
        $name = $data['name'] ?? $record->name;

        if ($code === '' || strlen($code) > 80) {
            throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_code')]]);
        }

        if ($id === null && ReferenceEntry::query()->where(['kind' => $kind, 'code' => $code])->exists()) {
            throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_duplicate')]]);
        }

        $parent = array_key_exists('parent_id', $data) ? $data['parent_id'] : $record?->parent_id;
        $this->validateParent($kind, $parent, $record?->registry_id);

        if ($record?->lpk && $name !== $record->name) {
            throw ValidationException::withMessages(['name' => __('jobboard_validation.lpk.original')]);
        }
        if ($record?->lpk && isset($data['code']) && $data['code'] !== $record->code) {
            throw ValidationException::withMessages(['code' => __('jobboard_validation.reference_code')]);
        }
        if ($record?->lpk && $parent !== $record->parent_id) {
            throw ValidationException::withMessages(['parent_id' => __('jobboard_validation.reference_parent')]);
        }
        if (in_array($kind, OccupationIndex::INDEXED, true) && isset($data['labels'])) {
            $saved = json_decode($record->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            if ($record?->lpk && isset($data['labels']['lt']) && ($saved['lt'] ?? null) !== $data['labels']['lt']) {
                throw ValidationException::withMessages(['labels.lt' => __('jobboard_validation.lpk.original')]);
            }
            $data['labels'] = array_replace($saved, $data['labels']);
        }

        $editedDescriptions = [];
        if (in_array($kind, OccupationIndex::INDEXED, true) && isset($data['description_labels'])) {
            $saved = json_decode($record->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            foreach ($data['description_labels'] as $language => $description) {
                if (($saved[$language] ?? null) !== $description) {
                    $editedDescriptions[$language] = 'editor';
                }
            }
            $data['description_labels'] = array_replace($saved, $data['description_labels']);
        }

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
            'labels' => isset($data['labels']) ? json_encode($data['labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : ($record->labels ?? '{}'),
            'description_labels' => isset($data['description_labels'])
                ? json_encode($data['description_labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : ($record->description_labels ?? '{}'),
            'description' => array_key_exists('description', $data) ? $data['description'] : $record?->description,
            'sort_order' => $data['sort_order'] ?? $record->sort_order ?? 0,
            'active' => $data['active'] ?? $record->active ?? true,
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
        if ($editedDescriptions) {
            $registryEntry->description_revisions = $editedDescriptions + ($registryEntry->description_revisions ?? []);
        }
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
            if (in_array($kind, ['subcategories', 'technologies', 'technology_specializations'], true)) {
                throw ValidationException::withMessages(['parent_id' => [__('jobboard_validation.reference_parent')]]);
            }

            return;
        }

        $allowedParents = match ($kind) {
            'subcategories' => ['categories'],
            'professions' => ['categories', 'subcategories'],
            'positions' => ['categories', 'subcategories', 'professions'],
            'industries', 'isco_groups', 'skill_groups' => [$kind],
            'skills' => ['skill_groups'],
            'benefits' => ['benefit_categories'],
            'technologies' => ['technology_categories'],
            'technology_specializations' => ['technologies'],
            default => [],
        };

        if (! ReferenceEntry::query()->whereKey($parent)->whereIn('kind', $allowedParents)->exists()) {
            throw ValidationException::withMessages(['parent_id' => [__('jobboard_validation.reference_parent')]]);
        }
        if (in_array($kind, ['industries', 'skill_groups', 'isco_groups'], true)) {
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
