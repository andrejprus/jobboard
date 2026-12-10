<?php

namespace App\Data\Companies;

final readonly class PublicCompanyFilters
{
    public function __construct(
        public ?string $search,
        public ?int $id,
        public ?string $countryCode,
        public ?int $industryId,
        public ?string $size,
        public bool $verifiedOnly,
        public bool $hiringOnly,
    ) {}
}
