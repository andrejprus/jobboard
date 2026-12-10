<?php

namespace App\Enums\TranslationManagement;

enum TranslationTaskStatus: string
{
    case Preview = 'preview';
    case Ready = 'ready';
    case Processing = 'processing';
    case Paused = 'paused';
    case Completed = 'completed';
    case Failed = 'failed';

    public function pausable(): bool
    {
        return $this === self::Ready || $this === self::Processing;
    }
}
