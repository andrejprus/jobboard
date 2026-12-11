<?php

namespace App\Http\Requests\Companies;

use App\Data\Companies\PublicCompanyFilters;
use App\Http\Requests\Support\PageRequest;
use App\Models\Geography\Country;
use App\Models\JobCategories\ReferenceEntry;
use App\Rules\Companies\CompanyFields;
use App\Rules\Fields;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class PublicCompanyPageRequest extends PageRequest
{
    protected function prepareForValidation(): void
    {
        $country = CompanyFields::country($this->input('country_code'));
        if ($country !== null) {
            $this->merge(['country_code' => $country]);
        }
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'q' => Fields::text(100)->nullable(),
            'id' => Fields::id()->nullable(),
            'country_code' => Fields::countryCode()->nullable()->rule(Rule::exists(Country::class, 'code')->where('is_active', true)),
            'industry_id' => Fields::id()->nullable()->rule(Rule::exists(ReferenceEntry::class, 'id')->where('kind', 'industries')->where('active', true)),
            'size' => Fields::text(100)->nullable(),
            'verified' => FluentRule::boolean()->nullable(),
            'has_jobs' => FluentRule::boolean()->nullable(),
        ];
    }

    public function filters(): PublicCompanyFilters
    {
        return new PublicCompanyFilters(
            search: $this->validated('q'),
            id: $this->safe()->nullableInteger('id'),
            countryCode: $this->validated('country_code'),
            industryId: $this->safe()->nullableInteger('industry_id'),
            size: $this->validated('size'),
            verifiedOnly: $this->safe()->boolean('verified'),
            hiringOnly: $this->safe()->boolean('has_jobs'),
        );
    }
}
