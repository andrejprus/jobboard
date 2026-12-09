<?php

namespace App\Data\JobOffers;

final readonly class OfferTerms
{
    public function __construct(
        public string $title,
        public ?string $terms,
        public string $expiresOn,
        public ?array $document = null,
    ) {}

    public static function fromValidated(array $data): self
    {
        return new self($data['title'], $data['terms'] ?? null, $data['expires_on'], $data['terms_document'] ?? null);
    }
}
