<?php

namespace App\Enums\Jobs;

/** Derived from the persisted status and the vacancy lifecycle timestamps. */
enum JobLifecycle: string
{
    case Active = 'active';
    case Draft = 'draft';
    case Paused = 'paused';
    case Closed = 'closed';
    case Archived = 'archived';
    case Expired = 'expired';

    public function isTerminal(): bool
    {
        return $this === self::Archived;
    }
}
