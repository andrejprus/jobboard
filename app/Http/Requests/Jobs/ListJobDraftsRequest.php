<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Companies\CompanyPageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ListJobDraftsRequest extends CompanyPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => Fields::text(150)->nullable(),
            'new_only' => FluentRule::boolean()->sometimes(),
        ];
    }
}
