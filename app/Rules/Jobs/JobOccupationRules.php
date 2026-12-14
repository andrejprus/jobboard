<?php

namespace App\Rules\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\OccupationPaths;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;

final class JobOccupationRules
{
    public static function normalize(array $form): array
    {
        foreach (['category_id', 'subcategory_id', 'profession_id', 'specialization_id'] as $field) {
            if (isset($form[$field])) {
                $form[$field] = (int) $form[$field];
            }
        }
        foreach (['additional_category_ids', 'required_certification_ids', 'preferred_certification_ids', 'required_skill_ids', 'preferred_skill_ids'] as $field) {
            if (isset($form[$field])) {
                $form[$field] = array_map(intval(...), $form[$field]);
            }
        }

        return $form;
    }

    /** Validate the combined record, including partial updates and restored drafts. */
    public static function merge(array $previous, array $patch, string $prefix = 'form.'): array
    {
        $patch = self::normalize($patch);
        $previous = self::normalize($previous);
        $path = ['category_id', 'subcategory_id', 'profession_id', 'specialization_id'];
        foreach ($path as $depth => $parent) {
            if (! array_key_exists($parent, $patch) || ($previous[$parent] ?? null) === $patch[$parent]) {
                continue;
            }
            foreach (array_slice($path, $depth + 1) as $child) {
                if (isset($previous[$child]) && ! array_key_exists($child, $patch)) {
                    $patch[$child] = null;
                }
            }
        }
        $form = array_replace($previous, $patch);
        $errors = [];
        self::validate($form, $errors);
        if ($errors !== []) {
            $messages = [];
            foreach ($errors as $key => $error) {
                $field = substr($key, 5);
                if (str_starts_with($field, 'preferred_certification_ids.') && ! array_key_exists('preferred_certification_ids', $patch)
                    && isset($patch['required_certification_ids'])) {
                    $duplicate = $form['preferred_certification_ids'][substr($field, strrpos($field, '.') + 1)];
                    $index = array_search($duplicate, $patch['required_certification_ids'], true);
                    if ($index !== false) {
                        $field = 'required_certification_ids.'.$index;
                    }
                }
                $messages[$prefix.$field] = $error;
            }
            throw ValidationException::withMessages($messages);
        }

        return $form;
    }

    /** @param array<string, string> $errors */
    public static function validate(array $form, array &$errors): void
    {
        $profession = $form['profession_id'] ?? null;
        $specialization = $form['specialization_id'] ?? null;
        $subcategory = $form['subcategory_id'] ?? null;
        $categories = $form['additional_category_ids'] ?? [];
        $role = null;

        if ($subcategory !== null || $profession !== null) {
            $category = ReferenceEntry::query()->where('kind', ReferenceKind::Categories)
                ->where('native_id', $form['category_id'] ?? null)->where('active', true)->value('id');
            $validParent = $category !== null && ($subcategory === null || ReferenceEntry::query()
                ->whereKey($subcategory)->where('kind', ReferenceKind::Subcategories)->where('parent_id', $category)->where('active', true)->exists());
            if ($subcategory !== null && ! $validParent) {
                $errors['form.subcategory_id'] = Lang::string('jobboard_validation.subcategory');
            }
            if ($profession !== null) {
                $role = $validParent ? ReferenceEntry::query()->whereKey($profession)->where('kind', ReferenceKind::Professions)
                    ->where('active', true)->withoutInactiveAncestors()->inOccupationBranch((int) ($subcategory ?? $category))
                    ->when($categories !== [], static fn (Builder $query) => $query->with(['parent.parent', 'secondaryBranches.parent']))
                    ->first(['id', 'parent_id']) : null;
                if ($role === null) {
                    $errors['form.profession_id'] = Lang::string('jobboard_validation.occupation_branch');
                }
            }
        }

        if ($specialization !== null && ($profession === null || ! ReferenceEntry::query()->whereKey($specialization)
            ->where('active', true)->withoutInactiveAncestors()->specializesOccupation($profession)->exists())) {
            $errors['form.specialization_id'] = Lang::string('jobboard_validation.occupation_branch');
        }

        if ($categories !== []) {
            // Unregistered historical categories have no taxonomy to constrain them.
            $paths = $role === null ? [] : OccupationPaths::categoryIds($role);
            $allowed = Category::query()->visibleForDiscovery()->whereKey($categories)
                ->where(static fn (Builder $eligible) => $eligible->whereDoesntHave('referenceEntry')->orWhereIn('id', $paths))
                ->pluck('id')->all();
            foreach ($categories as $index => $id) {
                if (! in_array($id, $allowed, true) || $id === (int) ($form['category_id'] ?? 0)) {
                    $errors['form.additional_category_ids.'.$index] = Lang::string('jobboard_validation.related_category');
                }
            }
        }

        $certifications = [...($form['required_certification_ids'] ?? []), ...($form['preferred_certification_ids'] ?? [])];
        if ($certifications === []) {
            return;
        }
        $allowed = ReferenceEntry::query()->where('kind', 'certifications')->where('active', true)
            ->whereKey(array_unique($certifications))->pluck('id')->all();
        $seen = [];
        foreach (['required_certification_ids', 'preferred_certification_ids'] as $field) {
            foreach ($form[$field] ?? [] as $index => $id) {
                if (! in_array($id, $allowed, true) || isset($seen[$id])) {
                    $errors['form.'.$field.'.'.$index] = Lang::string('jobboard_validation.active_option');
                }
                $seen[$id] = true;
            }
        }
    }
}
