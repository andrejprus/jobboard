<?php

namespace App\Http\Requests\JobCategories;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

final class PublicReferenceFilters extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'locale' => Fields::text(12)->nullable(),
            'parent_id' => Fields::id()->nullable(),
        ];
    }
}
