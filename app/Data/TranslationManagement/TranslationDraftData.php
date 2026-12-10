<?php

namespace App\Data\TranslationManagement;

final readonly class TranslationDraftData
{
    public function __construct(
        public string $locale,
        public string $key,
        public string $text,
        public int $expectedRevision,
        public ?string $comment,
    ) {}
}
