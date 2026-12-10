<?php

namespace App\Enums\Localization;

use ArchTech\Enums\Values;

enum TranslationPermission: string
{
    use Values;

    case View = 'translations.view';
    case Create = 'translations.create';
    case Edit = 'translations.edit';
    case Review = 'translations.review';
    case Approve = 'translations.approve';
    case Publish = 'translations.publish';
    case Restore = 'translations.restore';
    case Import = 'translations.import';
    case Export = 'translations.export';
    case MachineTranslate = 'translations.machine_translate';
    case ManageLanguages = 'translations.manage_languages';
    case ManageGlossary = 'translations.manage_glossary';
    case ManageProviders = 'translations.manage_providers';
    case ManageSettings = 'translations.manage_settings';
}
