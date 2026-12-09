<?php

namespace App\Http\Requests\Geography;

use SanderMuller\FluentValidation\FluentRule;

final class SearchCitiesRequest extends SearchLocationsRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'type' => FluentRule::string()->nullable()->regex('/^[a-z][a-z_]{0,39}$/D')];
    }
}
