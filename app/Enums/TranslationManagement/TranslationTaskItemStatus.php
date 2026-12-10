<?php

namespace App\Enums\TranslationManagement;

enum TranslationTaskItemStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Skipped = 'skipped';
    case Failed = 'failed';
}
