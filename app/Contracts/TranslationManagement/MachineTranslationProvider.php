<?php

namespace App\Contracts\TranslationManagement;

use App\Data\TranslationManagement\MachineTranslationBatch;
use App\Data\TranslationManagement\TranslationKey;
use App\Models\Users\User;

interface MachineTranslationProvider
{
    public function configured(): bool;

    public function supports(string $locale): bool;

    /** @param array<string, TranslationKey> $definitions */
    public function translate(User $actor, string $locale, array $definitions): MachineTranslationBatch;
}
