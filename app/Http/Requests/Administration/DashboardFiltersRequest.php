<?php

namespace App\Http\Requests\Administration;

use App\Enums\Analytics\DashboardPeriod;
use App\Filters\Geography\LocationFilters;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class DashboardFiltersRequest extends FormRequest
{
    use HasFluentRules;

    private array $location;

    public function rules(): array
    {
        return [
            'period' => FluentRule::enum(DashboardPeriod::class)->sometimes(),
            ...LocationFilters::rules(),
            'country' => Fields::text(100)->nullable(),
            'city' => Fields::text(100)->nullable(),
            'locale' => Fields::text(12)->nullable(),
            'category' => Fields::id()->nullable(),
            'company' => Fields::id()->nullable(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->location = LocationFilters::resolve($validator->validated(), fail: false);
            foreach ($this->location['errors'] as $field => $message) {
                $validator->errors()->add($field === 'country' ? 'country_code' : $field, $message);
            }
        }];
    }

    public function location(): array
    {
        return $this->location;
    }
}
