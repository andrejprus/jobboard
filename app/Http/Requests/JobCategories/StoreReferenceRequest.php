<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;

final class StoreReferenceRequest extends SaveReferenceRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => Fields::text(150)->required(),
            'code' => Fields::text(80)->sometimes()->regex('/^[a-z0-9][a-z0-9_-]*$/D'),
        ];
    }
}
