<?php

namespace App\Enums\TranslationManagement;

enum TranslationDomain: string
{
    case Frontend = 'frontend';
    case Backend = 'backend';
    case Shared = 'shared';
    case Enums = 'enums';
    case Validation = 'validation';
    case Emails = 'emails';
    case Notifications = 'notifications';
    case Documents = 'documents';
    case Dictionaries = 'dictionaries';
    case Seo = 'seo';
    case Vendor = 'vendor';
}
