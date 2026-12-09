<?php

namespace App\Http\Requests\Employer;

use App\Rules\ValidPhoneNumber;
use App\Support\Companies\CompanyAccess;
use App\Validation\CompanyFields;
use App\Validation\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class CompanyProfileRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::COMPANY_MANAGE;

    public function rules(): array
    {
        $countryCode = $this->input('country_code');

        return [
            ...CompanyFields::rules(create: false),
            'website' => Fields::safeUrl(255)->nullable(),
            'logo' => Fields::safeUrl(255)->nullable(),
            'description' => Fields::text(10000)->nullable(),
            'legal_name' => Fields::text(255)->nullable(),
            'registration_number' => Fields::text(100)->nullable()->regex('/^[\pL\pN][\pL\pN .\/-]*$/uD'),
            'vat_number' => Fields::text(100)->nullable()->regex('/^[A-Za-z0-9][A-Za-z0-9 .\/-]*$/D'),
            'country' => Fields::text(100)->nullable(),
            'country_code' => Fields::countryCode()->nullable(),
            'region_id' => Fields::id()->nullable(),
            'city_id' => Fields::id()->nullable(),
            'legal_address' => Fields::text(255)->nullable(),
            'office_address' => Fields::text(255)->nullable(),
            'industry' => Fields::text(255)->nullable(),
            'size' => Fields::text(100)->nullable(),
            'employee_count' => FluentRule::integer()->nullable()->between(0, 100000000),
            'founded_year' => FluentRule::integer()->nullable()->between(1000, now()->year),
            'phone' => Fields::text(100)->nullable()->rule(new ValidPhoneNumber(
                is_string($countryCode) && preg_match('/^[A-Z]{2}$/Di', $countryCode) ? strtoupper($countryCode) : null,
            )),
            'email' => Fields::email()->nullable(),
            'social_links' => FluentRule::array()->nullable()->max(12)->each(Fields::safeUrl(255)->required()),
            'cover_url' => Fields::safeUrl(255)->nullable(),
            'office_photos' => FluentRule::array()->nullable()->max(16)->each(Fields::safeUrl(255)->required()),
            'history' => Fields::text(10000)->nullable(),
            'mission' => Fields::text(10000)->nullable(),
            'culture' => Fields::text(10000)->nullable(),
            'work_conditions' => Fields::text(10000)->nullable(),
            'benefits' => Fields::text(10000)->nullable(),
            'development' => Fields::text(10000)->nullable(),
            'hiring_process' => Fields::text(10000)->nullable(),
        ];
    }
}
