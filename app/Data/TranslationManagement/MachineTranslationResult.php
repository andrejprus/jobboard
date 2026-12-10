<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\TranslationSource;

final readonly class MachineTranslationResult
{
    public function __construct(
        public ?string $text,
        public TranslationSource $source,
        public ?string $code = null,
        public bool $retryable = false,
    ) {}
}
