<?php

namespace App\Http\Requests\Jobs;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class JobSearchRequest extends JobDiscoveryRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'page' => Fields::page()->sometimes(),
            'include' => FluentRule::field()->missing(),
        ];
    }
}
