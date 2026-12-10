<?php

namespace App\Http\Requests\Geography;

use App\Enums\Geography\LocationKind;
use App\Enums\Geography\LocationSort;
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
            'kind' => FluentRule::enum(LocationKind::class)->nullable(),
            'sort' => FluentRule::enum(LocationSort::class)->nullable(),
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
