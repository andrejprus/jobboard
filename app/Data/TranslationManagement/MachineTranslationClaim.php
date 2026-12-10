<?php

namespace App\Data\TranslationManagement;

use App\Models\TranslationManagement\TranslationTask;

final readonly class MachineTranslationClaim
{
    /** @param list<int> $indices */
    public function __construct(public TranslationTask $task, public array $indices) {}
}
