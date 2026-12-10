<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\TranslationDomain;

final readonly class TranslationKey
{
    public function __construct(
        public string $key,
        public string $group,
        public TranslationDomain $domain,
        public string $sourceText,
        public bool $usesVueFormat,
    ) {}

    public function sourceHash(): string
    {
        return hash('sha256', $this->sourceText);
    }
}
