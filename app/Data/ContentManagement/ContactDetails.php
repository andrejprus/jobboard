<?php

namespace App\Data\ContentManagement;

use App\Enums\ContentManagement\ContactMessageCategory;

final readonly class ContactDetails
{
    public function __construct(
        public string $name,
        public string $email,
        public string $message,
        public ?ContactMessageCategory $category,
        public ?string $subject,
        public bool $privacyAccepted,
    ) {}
}
