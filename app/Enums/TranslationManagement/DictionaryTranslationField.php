<?php

namespace App\Enums\TranslationManagement;

enum DictionaryTranslationField: string
{
    case Name = 'name';
    case Description = 'description';

    public function column(): string
    {
        return match ($this) {
            self::Name => 'labels',
            self::Description => 'description_labels',
        };
    }

    public function textLimit(): int
    {
        return match ($this) {
            self::Name => 150,
            self::Description => 2_000,
        };
    }
}
