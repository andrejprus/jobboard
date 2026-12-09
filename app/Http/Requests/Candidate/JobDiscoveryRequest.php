<?php

namespace App\Http\Requests\Candidate;

use App\Support\Geography\LocationFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class JobDiscoveryRequest extends FormRequest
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

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                LocationFilters::resolve($validator->validated());
            }
        }];
    }
}
