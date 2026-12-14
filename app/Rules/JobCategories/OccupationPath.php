<?php

namespace App\Rules\JobCategories;

use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Validation\ValidationException;

final class OccupationPath
{
    private const MAP = [
        'category_key' => ['categories', 'category_id'],
        'subcategory_code' => ['subcategories', 'subcategory_id'],
        'profession_code' => ['professions', 'profession_id'],
    ];

    /** Codes are external identifiers. Application forms persist only the canonical IDs. */
    public static function resolve(array $values, string $prefix = '', bool $infer = true): array
    {
        foreach (self::MAP as $codeField => [$kind,$idField]) {
            $code = $values[$codeField] ?? null;
            unset($values[$codeField]);
            if ($code === null || $code === '') {
                continue;
            }
            $id = is_string($code) && strlen($code) <= 80 ? ReferenceEntry::query()
                ->where('kind', $kind)->where('active', true)->withoutInactiveAncestors()->where('code', $code)
                ->value($kind === 'categories' ? 'native_id' : 'id') : null;
            if ($id === null || (isset($values[$idField]) && ! self::same($values[$idField], $id))) {
                self::invalid($prefix.$codeField);
            }
            $values[$idField] = $id;
        }

        $profession = $values['profession_id'] ?? null;
        $subcategory = $values['subcategory_id'] ?? null;
        $category = $values['category_id'] ?? null;
        if ($profession === null && $subcategory === null) {
            return $values;
        }
        $id = $profession ?? $subcategory;
        if ((! is_int($id) && ! is_string($id)) || ! ctype_digit((string) $id)) {
            return $values;
        }
        $kind = $profession !== null ? 'professions' : 'subcategories';
        $entry = ReferenceEntry::query()->where('kind', $kind)->where('active', true)->withoutInactiveAncestors()
            ->with(['parent:id,kind,native_id,parent_id', 'parent.parent:id,kind,native_id'])
            ->find((int) $id);
        $field = $profession !== null ? 'profession_id' : 'subcategory_id';
        if (! $entry) {
            self::invalid($prefix.$field);
        }
        $branch = $profession !== null ? $entry->parent : $entry;
        $root = $branch?->kind === 'categories' ? $branch : $branch?->parent;
        $wrongBranch = $subcategory !== null && ($branch?->kind !== 'subcategories' || ! self::same($subcategory, $branch->id));
        $wrongRoot = $category !== null && ($root?->kind !== 'categories' || ! self::same($category, $root->native_id));
        if ($wrongBranch || $wrongRoot) {
            if ($profession === null || ReferenceEntry::query()->whereKey($entry->id)->fromLpk()->exists()) {
                self::invalid($prefix.$field);
            }
            $linked = $entry->secondaryBranches()->where('active', true)->withoutInactiveAncestors()->with('parent')
                ->when($subcategory !== null, fn ($query) => $query->whereKey((int) $subcategory)
                    ->where($entry->qualifyColumn('kind'), 'subcategories'))
                ->when($category !== null, fn ($query) => $query->where(static fn ($match) => $match
                    ->where(static fn ($root) => $root->where($entry->qualifyColumn('kind'), 'categories')->where('native_id', (int) $category))
                    ->orWhereRelation('parent', 'native_id', (int) $category)))
                ->orderBy($entry->getQualifiedKeyName())->first();
            if (! $linked) {
                self::invalid($prefix.$field);
            }
            $branch = $linked;
            $root = $branch->kind === 'categories' ? $branch : $branch->parent;
        }

        if ($infer && $root?->native_id !== null) {
            $values['category_id'] = $root->native_id;
            if ($branch->kind === 'subcategories') {
                $values['subcategory_id'] = $branch->id;
            }
        }

        return $values;
    }

    /** Preserve only stable codes in candidate data, including four-digit groups without job titles. */
    public static function codes(array $patch, array $original = []): array
    {
        $selection = array_intersect_key($patch, self::MAP);
        $changed = $selection && array_diff_assoc($selection, $original);
        $specialization = $patch['specialization_id'] ?? null;
        if ($specialization !== null) {
            $patch['specialization_id'] = (int) $specialization;
        }
        if (! $changed && ($specialization === null || (int) $specialization === ($original['specialization_id'] ?? null))) {
            return $patch;
        }
        foreach (['category_key' => ['subcategory_code', 'profession_code'], 'subcategory_code' => ['profession_code']] as $parent => $children) {
            if (! array_key_exists($parent, $selection) || ($original[$parent] ?? null) === $selection[$parent]) {
                continue;
            }
            foreach ($children as $child) {
                if (! array_key_exists($child, $selection) && isset($original[$child])) {
                    $selection[$child] = null;
                }
            }
        }
        $field = isset($selection['profession_code']) ? 'profession_code' : (isset($selection['subcategory_code']) ? 'subcategory_code' : null);
        if ($field !== null) {
            $entry = ReferenceEntry::query()->where('kind', self::MAP[$field][0])->where('code', $selection[$field])
                ->where('active', true)->withoutInactiveAncestors()->with('parent.parent')->first();
            if (! $entry) {
                self::invalid($field);
            }
            $branch = $field === 'profession_code' ? $entry->parent : $entry;
            $category = $branch?->kind === 'categories' ? $branch : $branch?->parent;
            $otherCategory = isset($selection['category_key']) && $selection['category_key'] !== $category?->code;
            $otherBranch = isset($selection['subcategory_code']) && $selection['subcategory_code'] !== $branch?->code;
            if ($field === 'profession_code' && ($otherCategory || $otherBranch)
                && ! ReferenceEntry::query()->whereKey($entry->id)->fromLpk()->exists()) {
                $branch = $entry->secondaryBranches()->where('active', true)->withoutInactiveAncestors()->with('parent')
                    ->when(isset($selection['subcategory_code']), fn ($query) => $query->where($entry->qualifyColumn('kind'), 'subcategories')
                        ->where('code', $selection['subcategory_code']))
                    ->when(isset($selection['category_key']), fn ($query) => $query->where(static fn ($match) => $match
                        ->where(static fn ($root) => $root->where($entry->qualifyColumn('kind'), 'categories')->where('code', $selection['category_key']))
                        ->orWhereRelation('parent', 'code', $selection['category_key'])))
                    ->orderBy($entry->getQualifiedKeyName())->first();
                $category = $branch?->kind === 'categories' ? $branch : $branch?->parent;
            }
            $inferred = [
                'category_key' => $category?->code,
                'subcategory_code' => $branch?->kind === 'subcategories' ? $branch->code : null,
            ];
            foreach ($inferred as $key => $value) {
                if (isset($selection[$key]) && $selection[$key] !== $value) {
                    self::invalid($field);
                }
                if ($value !== null || isset($original[$key])) {
                    $selection[$key] = $value;
                }
            }
        }
        $profession = array_key_exists('profession_code', $selection) ? $selection['profession_code'] : ($original['profession_code'] ?? null);
        if ($specialization !== null) {
            $parent = isset($entry) && $field === 'profession_code' ? $entry->id : ($profession === null ? null : ReferenceEntry::query()
                ->where('kind', 'professions')->where('code', $profession)->where('active', true)
                ->withoutInactiveAncestors()->value('id'));
            if ($parent === null || ! ReferenceEntry::query()->whereKey((int) $specialization)
                ->where('active', true)->withoutInactiveAncestors()->specializesOccupation($parent)->exists()) {
                self::invalid('specialization_id');
            }
        } elseif ($profession !== ($original['profession_code'] ?? null) && isset($original['specialization_id'])) {
            $patch['specialization_id'] = null;
        }

        return array_replace($patch, $selection);
    }

    private static function same(mixed $value, ?int $id): bool
    {
        return $id !== null && (is_int($value) || is_string($value)) && (string) $value === (string) $id;
    }

    private static function invalid(string $field): never
    {
        throw ValidationException::withMessages([$field => __('jobboard_validation.occupation_branch')]);
    }
}
