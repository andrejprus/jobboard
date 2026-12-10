<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Enums\TranslationManagement\TranslationTaskSelection;

final readonly class MachineTranslationPlan
{
    /** @param list<string> $keys */
    public function __construct(
        public string $locale,
        public TranslationProvider $provider,
        public TranslationTaskSelection $selection,
        public ?TranslationDomain $domain,
        public ?string $group,
        public array $keys,
    ) {}
}
