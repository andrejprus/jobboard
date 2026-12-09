<?php

namespace App\Http\Requests\Companies;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Models\Companies\CompanyProfile;
use App\Rules\Companies\CompanyFields;
use App\Rules\Companies\ValidCompanyRegistrationNumber;
use App\Rules\Companies\ValidVatNumber;
use App\Rules\Fields;
use App\Rules\ValidPhoneNumber;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Support\Str;
use SanderMuller\FluentValidation\FluentRule;

final class CompanyProfileRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::COMPANY_MANAGE;

    private const NARRATIVE_LIMIT = 10000;

    public function rules(): array
    {
        $countryCode = $this->input('country_code');

        return [
            ...CompanyFields::rules(create: false),
            'website' => Fields::safeUrl(255)->nullable(),
            'logo' => Fields::safeUrl(255)->nullable(),
            'legal_name' => Fields::text(255)->nullable(),
            'registration_number' => Fields::text(100)->nullable()->rule(new ValidCompanyRegistrationNumber),
            'vat_number' => Fields::text(100)->nullable()->rule(new ValidVatNumber),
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
            ...$this->narrativeRules(),
        ];
    }

    private function narrativeRules(): array
    {
        $rules = [];
        foreach (CompanyProfile::DOCUMENT_FIELDS as $documentKey) {
            $rules[Str::beforeLast($documentKey, '_document')] = Fields::text(self::NARRATIVE_LIMIT)->nullable();
            $rules[$documentKey] = FluentRule::array(['type', 'content'])->nullable();
        }

        return $rules;
    }

    public function profileData(): array
    {
        $data = $this->validated();
        foreach (CompanyProfile::DOCUMENT_FIELDS as $documentKey) {
            $field = Str::beforeLast($documentKey, '_document');
            if (isset($data[$documentKey])) {
                $document = RichTextDocument::document($data[$documentKey], $documentKey, self::NARRATIVE_LIMIT);
                $text = trim(RichTextDocument::plain($document));
                $data[$field] = $text === '' ? null : $text;
                $data[$documentKey] = $data[$field] === null ? null : $document;
            } elseif (array_key_exists($field, $data)) {
                $data[$documentKey] = null;
            }
        }

        return $data;
    }
}
