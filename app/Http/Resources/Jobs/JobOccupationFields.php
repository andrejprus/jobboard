<?php

namespace App\Http\Resources\Jobs;

use App\Models\JobCategories\Category;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;

trait JobOccupationFields
{
    /** No database access here. Only queries that loaded the public labels expose them. */
    protected function occupationFields(Request $request): array
    {
        $locale = $request->attributes->get('api_locale') ?? app()->getLocale();
        $fallback = config('app.fallback_locale');
        $fields = [
            'category' => $this->whenLoaded('category', static function (Category $category) use ($locale, $fallback): ?string {
                $reference = $category->relationLoaded('referenceEntry') ? $category->getRelation('referenceEntry') : null;
                if ($reference && ! $reference->active) {
                    return null;
                }

                return ReferenceCatalog::label($reference ?? $category, $locale, $fallback, fallbackName: $category->name);
            }, null),
            'category_id' => $this->category_id,
        ];
        $form = $this->relationLoaded('jobFormDetails') ? $this->getRelation('jobFormDetails') : null;
        foreach (['subcategory', 'profession', 'specialization'] as $name) {
            $entry = $name === 'specialization' ? $form?->selectedSpecialization()
                : ($form?->relationLoaded($name) ? $form->getRelation($name) : null);
            if ($entry && $entry->active) {
                $fields[$name] = [
                    'id' => $entry->id, 'code' => $entry->code,
                    'name' => ReferenceCatalog::label($entry, $locale, $fallback),
                ];
            }
        }

        return $fields;
    }
}
