<?php

namespace App\Http\Requests\Jobs;

use App\Rules\JobCategories\OccupationPath;
use App\Rules\Jobs\JobFormRules;

trait ResolvesJobOccupation
{
    protected function prepareForValidation(): void
    {
        $this->merge(OccupationPath::resolve($this->only(['category_id', 'category_key', 'subcategory_id', 'subcategory_code', 'profession_id', 'profession_code'])));
    }

    private function occupationRules(): array
    {
        return JobFormRules::occupation(false);
    }

    private function occupationKeys(): array
    {
        return array_keys($this->occupationRules());
    }
}
