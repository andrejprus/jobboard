<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\TranslationTransition;

final readonly class BulkTranslationData
{
    /** @param list<TranslationTransitionData> $items */
    public function __construct(public string $locale, public TranslationTransition $transition, public array $items) {}
}
