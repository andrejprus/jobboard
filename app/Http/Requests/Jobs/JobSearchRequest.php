<?php

namespace App\Http\Requests\Jobs;

use SanderMuller\FluentValidation\FluentRule;
use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class JobSearchRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            ...LocationFilters::rules(),
            'search' => FluentRule::string()
                ->nullable()
                ->max(255),
            'category_id' => FluentRule::integer()
                ->nullable(),
            'type' => FluentRule::integer()
                ->nullable(),
            'country' => FluentRule::string()
                ->nullable()
                ->max(100),
            'city' => FluentRule::string()
                ->nullable()
                ->max(100),
            'company_id' => FluentRule::integer()
                ->nullable(),
        ];
    }
}
