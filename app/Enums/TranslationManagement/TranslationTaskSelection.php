<?php

namespace App\Enums\TranslationManagement;

enum TranslationTaskSelection: string
{
    case Missing = 'missing';
    case Outdated = 'outdated';
    case Selected = 'selected';
}
