<?php

namespace App\Data\TranslationManagement;

final readonly class TranslationImportData
{
    /** @param array<string|int, string> $entries */
    public function __construct(public string $locale, public array $entries, public bool $dryRun) {}
}
