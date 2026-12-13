<?php

namespace App\Queries\Jobs;

use App\Enums\Jobs\JobWorkMode;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Skills\Skill;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolve just the selected filters for the mobile chips, saved searches and API clients.
 * Lookup counts depend on the kinds of filters, not on the number of saved searches.
 *
 * @phpstan-type FilterLabel array{field: string, value: string, label: string}
 */
final class JobFilterLabels
{
    private const REFERENCE_IDS = ['subcategories', 'professions', 'positions', 'certifications'];

    private const REFERENCE_CODES = [
        'category_key' => 'categories',
        'subcategory_code' => 'subcategories',
        'profession_code' => 'professions',
    ];

    private const FIELDS = [
        'certifications' => 'certifications', 'contract_type' => 'contract_types',
        'category_id' => 'categories', 'category_ids' => 'categories',
        'subcategory_id' => 'subcategories', 'subcategory_ids' => 'subcategories',
        'profession_id' => 'professions', 'profession_ids' => 'professions',
        'specialization_id' => 'positions', 'certification_id' => 'certifications', 'skills' => 'skills', 'employment_type' => 'employment_types',
        'company_id' => 'companies', 'work_mode' => 'work_formats', 'benefits' => 'benefits',
        'languages' => 'languages', 'experience_level' => 'experience_levels', 'education_level' => 'education_levels',
    ];

    /** @return array{filter_labels?: list<FilterLabel>} */
    public function forResults(array $filters, array $location): array
    {
        $labels = $this->resolve([$filters], [$location])[0];

        return $labels === [] ? [] : ['filter_labels' => $labels];
    }

    /**
     * @param  array<int, array>  $selections
     * @param  array<int, array>|null  $places
     * @return array<int, list<FilterLabel>>
     */
    public function resolve(array $selections, ?array $places = null): array
    {
        $wanted = $codes = $items = $names = [];
        foreach ($selections as $index => $selection) {
            foreach (self::REFERENCE_CODES as $field => $kind) {
                $code = $selection[$field] ?? null;
                if (is_string($code) && $code !== '') {
                    $codes[$kind][$code] = $code;
                    $items[$index][] = [$field, $field, $code, $code];
                }
            }
            foreach (self::FIELDS as $field => $kind) {
                foreach ((array) ($selection[$field] ?? []) as $raw) {
                    if (! is_int($raw) && ! is_string($raw)) {
                        continue;
                    }
                    $value = (string) $raw;
                    $key = $field === 'work_mode' ? JobWorkMode::tryFrom($value)?->referenceCode() : $value;
                    if ($key !== null && $key !== '') {
                        $wanted[$kind][$key] = $key;
                        $items[$index][] = [$field, $kind, $value, $key];
                    }
                }
            }
        }

        $locale = app()->getLocale();
        $places ??= ValidLocationHierarchy::checkSearches($selections);
        $names['categories'] = $this->native(Category::class, $wanted['categories'] ?? [], $locale);
        $names['employment_types'] = $this->native(JobType::class, $wanted['employment_types'] ?? [], $locale);
        $names['skills'] = $this->native(Skill::class, $wanted['skills'] ?? [], $locale);
        if (isset($wanted['companies'])) {
            $names['companies'] = Company::query()->visibleInDirectory()->whereKey(array_values($wanted['companies']))
                ->pluck('name', 'id')->all();
        }
        if (isset($wanted['positions'])) {
            // An ESCO narrower occupation can also act as a specialization.
            $wanted['professions'] = ($wanted['professions'] ?? []) + $wanted['positions'];
        }
        unset($wanted['companies'], $wanted['categories'], $wanted['employment_types'], $wanted['skills']);
        if ($wanted !== [] || $codes !== []) {
            $entries = ReferenceEntry::query()->where('active', true)->withoutInactiveAncestors()
                ->where(static function (Builder $query) use ($wanted, $codes): void {
                    foreach ($codes as $kind => $values) {
                        $query->orWhere(static fn (Builder $group) => $group->where('kind', $kind)->whereIn('code', array_values($values)));
                    }
                    foreach ($wanted as $kind => $keys) {
                        $column = in_array($kind, self::REFERENCE_IDS, true) ? 'id' : 'code';
                        $query->orWhere(static fn (Builder $group) => $group->where('kind', $kind)->whereIn($column, array_values($keys)));
                    }
                })->get(['id', 'kind', 'name', 'labels', 'code']);
            foreach ($entries as $entry) {
                $key = in_array($entry->kind, self::REFERENCE_IDS, true) ? $entry->id : $entry->code;
                $label = ReferenceCatalog::label($entry, $locale, kind: $entry->kind);
                if (isset($wanted[$entry->kind][$key])) {
                    $names[$entry->kind][$key] = $label;
                }
                $field = array_search($entry->kind, self::REFERENCE_CODES, true);
                if ($field !== false) {
                    $names[$field][$entry->code] = $label;
                }
            }
        }

        if (isset($wanted['positions'])) {
            $names['positions'] = ($names['positions'] ?? []) + array_intersect_key($names['professions'] ?? [], $wanted['positions']);
        }
        $result = [];
        foreach ($selections as $index => $selection) {
            $result[$index] = [];
            foreach ($items[$index] ?? [] as [$field, $kind, $value, $key]) {
                if (isset($names[$kind][$key])) {
                    $result[$index][] = ['field' => $field, 'value' => $value, 'label' => $names[$kind][$key]];
                }
            }
            foreach (['country_code' => 'country', 'region_id' => 'region', 'city_id' => 'city'] as $field => $level) {
                $entry = $places[$index][$level] ?? null;
                if ($entry !== null && isset($selection[$field]) && empty($places[$index]['errors'])) {
                    $result[$index][] = [
                        'field' => $field, 'value' => (string) $selection[$field],
                        'label' => ReferenceCatalog::label($entry, $locale),
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * @param  class-string<Category|JobType|Skill>  $model
     * @return array<int, string>
     */
    private function native(string $model, array $ids, string $locale): array
    {
        if ($ids === []) {
            return [];
        }

        return $model::query()->visibleForDiscovery()->whereKey(array_values($ids))
            ->with('referenceEntry:id,kind,native_id,labels')->get(['id', 'name'])
            ->mapWithKeys(static fn (Category|JobType|Skill $record): array => [$record->id => ReferenceCatalog::label(
                $record->getRelation('referenceEntry') ?? $record, $locale, fallbackName: $record->name,
            )])->all();
    }
}
