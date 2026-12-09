<?php

namespace App\Http\Requests\Jobs;

use App\Filters\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class JobDiscoveryRequest extends FormRequest
{
    use HasFluentRules;
    use ValidatesJobLocations;

    public function rules(): array
    {
        return [
            ...LocationFilters::rules(),
            'search' => FluentRule::string()
                ->nullable()
                ->max(255),
            'category_id' => FluentRule::integer()
                ->nullable()
                ->exists('categories', 'id'),
            'type' => FluentRule::integer()
                ->nullable()
                ->exists('job_types', 'id'),
            'location' => FluentRule::string()
                ->nullable()
                ->max(150),
        ];
    }
}
