<?php

namespace App\Data\TranslationManagement;

final readonly class MachineTranslationBatch
{
    /** @param array<string, MachineTranslationResult> $results */
    public function __construct(public array $results, public int $characters = 0) {}
}
