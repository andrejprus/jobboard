<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;

final class TaxonomyRequest extends PublicReferenceFilters
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'subcategory_id' => Fields::id()->nullable(),
            'specialization_id' => Fields::id()->nullable(),
        ];
    }

    public function language(?string $fallback): string
    {
        return $this->validated('locale') ?? $this->attributes->get('api_locale') ?? $fallback ?? app()->getLocale();
    }
}
