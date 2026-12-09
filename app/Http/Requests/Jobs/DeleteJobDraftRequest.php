<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Fields;

final class DeleteJobDraftRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'revision' => Fields::id()->required(),
        ];
    }
}
