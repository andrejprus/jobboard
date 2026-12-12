<?php

namespace App\Http\Requests\JobCategories;

use App\Queries\JobCategories\TaxonomyQuality;
use App\Rules\Fields;

final class TaxonomyTreeRequest extends PublicReferenceFilters
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'issue' => Fields::text(64)->nullable()->in(TaxonomyQuality::ISSUES),
        ];
    }
}
