<?php

namespace App\Http\Requests\Companies;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;

final class PublicCompanyPageRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'q' => Fields::text(100)->nullable(),
            'id' => Fields::id()->nullable(),
        ];
    }
}
