<?php

namespace App\Rules\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Support\Facades\Lang;

final class JobOccupationRules
{
    public static function normalize(array $form): array
    {
        foreach (['profession_id', 'specialization_id'] as $field) {
            if (isset($form[$field])) {
                $form[$field] = (int) $form[$field];
            }
        }
        foreach (['additional_category_ids', 'required_certification_ids', 'preferred_certification_ids'] as $field) {
            if (isset($form[$field])) {
                $form[$field] = array_map(intval(...), $form[$field]);
            }
        }

        return $form;
    }

    /** @param array<string, string> $errors */
    public static function validate(array $form, array &$errors): void
    {
        $profession = $form['profession_id'] ?? null;
        $specialization = $form['specialization_id'] ?? null;
        $subcategory = $form['subcategory_id'] ?? null;

        if ($subcategory !== null || $profession !== null) {
            $category = ReferenceEntry::query()->where('kind', ReferenceKind::Categories)
                ->where('native_id', $form['category_id'] ?? null)->where('active', true)->value('id');
            $validParent = $category !== null && ($subcategory === null || ReferenceEntry::query()
                ->whereKey($subcategory)->where('kind', ReferenceKind::Subcategories)->where('parent_id', $category)->where('active', true)->exists());
            if ($subcategory !== null && ! $validParent) {
                $errors['form.subcategory_id'] = Lang::string('jobboard_validation.subcategory');
            }
            if ($profession !== null && (! $validParent || ! ReferenceEntry::query()->whereKey($profession)->where('kind', ReferenceKind::Professions)
                ->where('active', true)->withoutInactiveAncestors()->inOccupationBranch((int) ($subcategory ?? $category))
                ->exists())) {
                $errors['form.profession_id'] = Lang::string('jobboard_validation.occupation_branch');
            }
        }

        if ($specialization !== null && ($profession === null || ! ReferenceEntry::query()->whereKey($specialization)
            ->where('active', true)->withoutInactiveAncestors()->specializesOccupation($profession)->exists())) {
            $errors['form.specialization_id'] = Lang::string('jobboard_validation.occupation_branch');
        }

        $categories = $form['additional_category_ids'] ?? [];
        if ($categories !== []) {
            $allowed = Category::query()->visibleForDiscovery()->whereKey($categories)->pluck('id')->all();
            foreach ($categories as $index => $id) {
                if (! in_array($id, $allowed, true) || $id === (int) ($form['category_id'] ?? 0)) {
                    $errors['form.additional_category_ids.'.$index] = Lang::string('jobboard_validation.active_option');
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
