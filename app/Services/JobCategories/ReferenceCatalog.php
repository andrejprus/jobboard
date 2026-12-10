<?php

namespace App\Services\JobCategories;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Queries\Geography\GeographicReferences;
use App\Services\Localization\ManagedLanguage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Locale;

final class ReferenceCatalog
{
    public const KINDS = [
        'categories', 'subcategories', 'professions', 'positions', 'skills', 'skill_synonyms', 'industries',
        'countries', 'regions', 'cities', 'currencies', 'languages', 'language_levels',
        'education_levels', 'experience_levels', 'employment_types', 'work_formats', 'contract_types',
        'benefits', 'application_statuses', 'rejection_reasons',
    ];

    public const READ_ONLY_KINDS = ['countries', 'regions', 'cities', 'skill_synonyms', 'application_statuses'];

    private const NATIVE = [
        'categories' => Category::class,
        'skills' => Skill::class,
        'employment_types' => JobType::class,
    ];

    public function entries(string $kind, bool $includeInactive = false): Builder
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);

        if (isset(GeographicReferences::KINDS[$kind])) {
            return GeographicReferences::entries($kind, $includeInactive);
        }
        if ($kind === 'skill_synonyms') {
            return $this->synonymEntries($includeInactive);
        }

        $model = self::NATIVE[$kind] ?? null;

        if ($model === null) {
            $entries = DB::table('reference_entries as registry')->where('registry.kind', $kind)
                ->selectRaw('registry.id, registry.id AS registry_id, registry.code, registry.name, registry.created_at, registry.updated_at')
                ->when(! $includeInactive, fn (Builder $q) => $q->where('registry.active', true));
        } else {
            $table = (new $model)->getTable();
            $code = $kind === 'skills' ? 'CAST(native.id AS TEXT)' : 'native.slug';
            $entries = DB::table("{$table} as native")
                ->leftJoin('reference_entries as registry', fn ($join) => $join
                    ->on('registry.native_id', '=', 'native.id')->where('registry.kind', '=', $kind))
                ->selectRaw("native.id, registry.id AS registry_id, COALESCE(registry.code, {$code}) AS code, native.name,
                    native.created_at, COALESCE(registry.updated_at, native.updated_at) AS updated_at")
                ->when(! $includeInactive, fn (Builder $q) => $q->whereRaw('COALESCE(registry.active, 1) = 1'));
        }

        $tableAlias = $model === null ? 'registry' : 'native';
        if (! $includeInactive) {
            self::excludeInactiveAncestors($entries, $kind, 'registry');
        }

        return $entries->leftJoin('reference_entries as registry_parent', 'registry_parent.id', '=', 'registry.parent_id')->addSelect([
            'registry.labels', 'registry.description', 'registry.description_labels', 'registry.parent_id',
            'registry_parent.kind as parent_kind',
        ])->when($includeInactive, fn (Builder $query) => $query->addSelect(['registry.description_document', 'registry_parent.name as parent_name']))
            ->selectRaw('COALESCE(registry.active, 1) AS active, COALESCE(registry.sort_order, 0) AS sort_order')
            ->orderByRaw('COALESCE(registry.sort_order, 0)')->orderBy("{$tableAlias}.name")->orderBy("{$tableAlias}.id");
    }

    public static function excludeInactiveAncestors(Builder $entries, string $kind, string $table = 'reference_entries'): Builder
    {
        if (! in_array($kind, ['subcategories', 'professions', 'positions'], true)) {
            return $entries;
        }

        return $entries->whereNotExists(fn (Builder $parents) => $parents->selectRaw('1')->from('reference_entries as parent')
            ->leftJoin('reference_entries as grandparent', 'grandparent.id', '=', 'parent.parent_id')
            ->leftJoin('reference_entries as root', 'root.id', '=', 'grandparent.parent_id')
            ->whereColumn('parent.id', $table.'.parent_id')
            ->where(fn (Builder $status) => $status->where('parent.active', false)->orWhere('grandparent.active', false)->orWhere('root.active', false)));
    }

    public static function label(object $entry, ?string $locale, ?string $fallbackLocale = null, ?string $kind = null): string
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

        return $entry->name;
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
        $table = isset(self::NATIVE[$kind]) ? 'native' : 'registry';

        return $this->entries($kind, includeInactive: true)->where("{$table}.id", $id)->first()
            ?? abort(404);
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

        if ($id === null && DB::table('reference_entries')->where(['kind' => $kind, 'code' => $code])->exists()) {
            throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_duplicate')]]);
        }

        $parent = array_key_exists('parent_id', $data) ? $data['parent_id'] : $record?->parent_id;
        $this->validateParent($kind, $parent);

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
        if (array_key_exists('description_document', $data)) {
            $attributes['description_document'] = $data['description_document'] === null ? null
                : json_encode($data['description_document'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        if ($record?->registry_id) {
            DB::table('reference_entries')->where('id', $record->registry_id)->update($attributes);
            $registryId = $record->registry_id;
        } else {
            $registryId = DB::table('reference_entries')->insertGetId([...$attributes, 'created_at' => now()]);
        }

        $entry = $this->find($kind, $nativeId ?? $registryId);

        if ($kind === 'skills') {
            if (array_key_exists('synonyms', $data)) {
                $this->replaceSkillSynonyms($entry->id, $data['synonyms']);
            }
            $this->loadSkillSynonyms(collect([$entry]));
        }

        return $entry;
    }

    private function synonymEntries(bool $includeInactive): Builder
    {
        $source = DB::table('skill_synonyms as synonym')
            ->join('skills as skill', 'skill.id', '=', 'synonym.skill_id')
            ->leftJoin('reference_entries as metadata', fn ($join) => $join->on('metadata.native_id', '=', 'skill.id')->where('metadata.kind', 'skills'))
            ->select(['synonym.id', 'synonym.name', 'synonym.skill_id as parent_id', 'synonym.created_at', 'synonym.updated_at'])
            ->selectRaw("'synonym-' || synonym.id AS code, NULL AS registry_id, NULL AS labels, NULL AS description_labels,
                NULL AS description, 'skills' AS parent_kind, COALESCE(metadata.active, 1) AS active, 0 AS sort_order");

        return DB::query()->fromSub($source, 'registry')->when(! $includeInactive, fn (Builder $query) => $query->where('active', true))
            ->orderBy('name')->orderBy('id');
    }

    private static function localized(?string $json, ?string $locale, ?string $fallbackLocale): ?string
    {
        if ($json === null || $json === '{}') {
            return null;
        }

        $translations = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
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

    private function validateParent(string $kind, ?int $parent): void
    {
        if ($parent === null) {
            return;
        }

        $allowedParents = match ($kind) {
            'subcategories' => ['categories'],
            'professions' => ['categories', 'subcategories'],
            'positions' => ['categories', 'subcategories', 'professions'],
            default => [],
        };

        if (! DB::table('reference_entries')->where('id', $parent)->whereIn('kind', $allowedParents)->exists()) {
            throw ValidationException::withMessages(['parent_id' => [__('jobboard_validation.reference_parent')]]);
        }
    }
}
