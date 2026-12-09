<?php

namespace App\Http\Requests\Geography;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class SearchLocationsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'q' => Fields::text(120)->nullable(),
            'locale' => FluentRule::string()->nullable()->regex(Fields::LOCALE_PATTERN),
            'id' => Fields::id()->nullable(),
            'code' => Fields::countryCode()->nullable(),
            'kind' => FluentRule::field()->nullable()->in(['country', 'region', 'city']),
            'sort' => FluentRule::field()->nullable()->in(['default', 'name']),
            'page' => Fields::perPage(10000)->nullable(),
            'per_page' => Fields::perPage()->nullable(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public function locale(): string
    {
        return $this->validated('locale') ?? app()->getLocale();
    }
}
