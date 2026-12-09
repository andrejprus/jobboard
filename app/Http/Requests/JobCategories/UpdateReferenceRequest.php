<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateReferenceRequest extends SaveReferenceRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => Fields::text(150)->sometimes()->required(),
            'code' => FluentRule::field()->prohibited(),
        ];
    }
}
