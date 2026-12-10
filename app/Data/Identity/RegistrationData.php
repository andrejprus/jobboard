<?php

namespace App\Data\Identity;

use App\Data\Companies\CompanyData;
use App\Data\Companies\CompanyRegistrationDetails;
use App\Enums\Identity\Cabinet;

final readonly class RegistrationData
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        #[\SensitiveParameter] public string $password,
        public string $locale,
        public ?string $country,
        public ?string $termsVersion,
        public bool $requiresTermsVersion,
        public bool $marketingConsent,
        public ?int $regionId,
        public ?int $cityId,
        public ?CompanyData $company,
    ) {}

    public static function fromValidated(#[\SensitiveParameter] array $data, Cabinet $cabinet, bool $requiresTermsVersion): self
    {
        $company = $cabinet === Cabinet::Employer ? new CompanyData(
            name: $data['company_name'],
            registration: new CompanyRegistrationDetails(
                country: $data['company_country'],
                phone: $data['phone'] ?? null,
                number: $data['company_registration_number'] ?? null,
                email: $data['work_email'] ?? null,
                regionId: isset($data['company_region_id']) ? (int) $data['company_region_id'] : null,
                cityId: isset($data['company_city_id']) ? (int) $data['company_city_id'] : null,
            ),
        ) : null;

        return new self(
            firstName: $data['first_name'],
            lastName: $data['last_name'],
            email: $data['email'],
            password: $data['password'],
            locale: $data['preferred_locale'],
            country: $data['country_code'] ?? null,
            termsVersion: $data['terms_version'] ?? null,
            requiresTermsVersion: $requiresTermsVersion,
            marketingConsent: (bool) ($data['marketing_consent'] ?? false),
            regionId: isset($data['region_id']) ? (int) $data['region_id'] : null,
            cityId: isset($data['city_id']) ? (int) $data['city_id'] : null,
            company: $company,
        );
    }
}
