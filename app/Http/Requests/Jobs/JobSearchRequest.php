<?php

namespace App\Http\Requests\Jobs;

use App\Filters\Geography\LocationFilters;
use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class JobSearchRequest extends PageRequest
{
    use ValidatesJobLocations;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...LocationFilters::rules(),
            'search' => FluentRule::string()
                ->nullable()
                ->max(255),
            'category_id' => Fields::id()->nullable(),
            'type' => Fields::id()->nullable(),
            'country' => FluentRule::string()
                ->nullable()
                ->max(100),
            'city' => FluentRule::string()
                ->nullable()
                ->max(100),
            'company_id' => Fields::id()->nullable(),
        ];
    }
}
