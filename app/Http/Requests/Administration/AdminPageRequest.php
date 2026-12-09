<?php

namespace App\Http\Requests\Administration;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;

class AdminPageRequest extends PageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'per_page' => Fields::perPage()->sometimes()];
    }

    public function pageSize(): int
    {
        return $this->safe()->integer('per_page', 20);
    }
}
