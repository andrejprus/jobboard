<?php

namespace App\Data\Companies;

final readonly class CompanyRegistrationDetails
{
    public function __construct(
        public string $country,
        public ?string $phone,
        public ?string $number,
        public ?string $email,
        public ?int $regionId,
        public ?int $cityId,
    ) {}
}
