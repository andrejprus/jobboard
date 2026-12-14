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

    private const int PAGE_SIZE = 50;

    public function rules(): array
    {
        $adminList = $this->routeIs(
            'audience.admin.geography.countries',
            'audience.admin.geography.regions',
            'audience.admin.geography.country-cities',
            'audience.admin.geography.region-cities',
            'audience.admin.geography.search',
        );

        return [
            'q' => Fields::text(120)->nullable(),
            'locale' => FluentRule::string()->nullable()->regex(Fields::LOCALE_PATTERN),
            'id' => Fields::id()->nullable(),
            'code' => Fields::countryCode()->nullable(),
            'kind' => FluentRule::enum(LocationKind::class)->nullable(),
            ...($adminList ? ['is_active' => FluentRule::boolean()->sometimes()] : []),
            'sort' => FluentRule::enum(LocationSort::class)->nullable(),
            // A filtered directory can span more than 10,000 pages. Keep the offset a valid integer.
            'page' => Fields::perPage($adminList ? intdiv(PHP_INT_MAX, self::PAGE_SIZE) : 10000)->nullable(),
            'per_page' => Fields::perPage(self::PAGE_SIZE)->nullable(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public function locale(): string
    {
        return $this->validated('locale') ?? app()->getLocale();
    }
}
