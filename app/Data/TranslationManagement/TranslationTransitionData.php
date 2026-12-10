<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\TranslationTransition;

final readonly class TranslationTransitionData
{
    public function __construct(
        public string $locale,
        public string $key,
        public TranslationTransition $transition,
        public int $expectedRevision,
        public ?int $restoreRevision,
        public ?string $comment,
    ) {}
}
