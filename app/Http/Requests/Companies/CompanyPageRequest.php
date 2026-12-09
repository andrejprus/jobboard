<?php

namespace App\Http\Requests\Companies;

use App\Rules\Fields;

class CompanyPageRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'page' => Fields::page()->sometimes()];
    }

    public function pageNumber(): int
    {
        return $this->safe()->integer('page', 1);
    }
}
