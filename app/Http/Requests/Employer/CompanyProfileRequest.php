<?php

namespace App\Http\Requests\Employer;

use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;

class CompanyProfileRequest extends FormRequest
{
    public function authorize(CompanyContext $context): bool
    {
        $context->require(CompanyAccess::COMPANY_MANAGE);

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'logo' => ['nullable', 'url:http,https', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'vat_number' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'country_code' => ['nullable', 'alpha:ascii', 'size:2'],
            'region_id' => ['nullable', 'integer', 'min:1'],
            'city_id' => ['nullable', 'integer', 'min:1'],
            'legal_address' => ['nullable', 'string', 'max:255'],
            'office_address' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:255'],
            'size' => ['nullable', 'string', 'max:100'],
            'employee_count' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'founded_year' => ['nullable', 'integer', 'min:1000', 'max:'.now()->year],
            'phone' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'social_links' => ['nullable', 'array', 'max:12'],
            'social_links.*' => ['required', 'url:http,https', 'max:255'],
            'cover_url' => ['nullable', 'url:http,https', 'max:255'],
            'office_photos' => ['nullable', 'array', 'max:16'],
            'office_photos.*' => ['required', 'url:http,https', 'max:255'],
            'history' => ['nullable', 'string', 'max:10000'],
            'mission' => ['nullable', 'string', 'max:10000'],
            'culture' => ['nullable', 'string', 'max:10000'],
            'work_conditions' => ['nullable', 'string', 'max:10000'],
            'benefits' => ['nullable', 'string', 'max:10000'],
            'development' => ['nullable', 'string', 'max:10000'],
            'hiring_process' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
