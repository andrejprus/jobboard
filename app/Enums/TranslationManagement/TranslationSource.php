<?php

namespace App\Enums\TranslationManagement;

enum TranslationSource: string
{
    case LanguageFile = 'language_file';
    case Manual = 'manual';
    case Imported = 'imported';
    case MachineTranslation = 'machine_translation';
    case TranslationMemory = 'translation_memory';
}
