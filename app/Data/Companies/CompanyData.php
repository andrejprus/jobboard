<?php

namespace App\Data\Companies;

use Illuminate\Support\Arr;

final readonly class CompanyData
{
    /** @param array{description?: ?string, website?: ?string, logo?: ?string} $attributes */
    public function __construct(
        public string $name,
        public array $attributes = [],
        public ?array $descriptionDocument = null,
        public ?CompanyRegistrationDetails $registration = null,
    ) {}

    public static function fromValidated(array $data): self
    {
        return new self($data['name'], Arr::only($data, ['description', 'website', 'logo']), $data['description_document'] ?? null);
    }
}
