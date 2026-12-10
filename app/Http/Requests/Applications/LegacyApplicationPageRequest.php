<?php

namespace App\Http\Requests\Applications;

use App\Http\Requests\Companies\CompanyPageRequest;
use App\Rules\Fields;

final class LegacyApplicationPageRequest extends CompanyPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'per_page' => Fields::perPage()->sometimes(),
            'job_id' => Fields::id()->sometimes()->required(),
        ];
    }

    public function pageSize(): int
    {
        return $this->safe()->integer('per_page', 50);
    }
}
