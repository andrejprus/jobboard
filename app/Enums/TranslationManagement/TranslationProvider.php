<?php

namespace App\Enums\TranslationManagement;

enum TranslationProvider: string
{
    case Memory = 'memory';
    case DeepL = 'deepl';

    public function external(): bool
    {
        return $this === self::DeepL;
    }

    public function translationKey(): string
    {
        return 'enums.translation_provider.'.$this->value.'.label';
    }
}
