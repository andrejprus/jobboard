<?php

namespace App\Enums\Jobs;

/** Established discovery API work-mode shortcuts backed by codes in the editable catalog. */
enum JobWorkMode: string
{
    case Office = 'office';
    case Hybrid = 'hybrid';
    case Remote = 'remote';

    public function referenceCode(): string
    {
        return match ($this) {
            self::Office => 'onsite',
            self::Hybrid, self::Remote => $this->value,
        };
    }
}
