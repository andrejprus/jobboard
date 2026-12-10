<?php

namespace App\Enums\Jobs;

enum JobCommand: string
{
    case Publish = 'publish';
    case Pause = 'pause';
    case Extend = 'extend';
    case Close = 'close';
    case Archive = 'archive';
    case Copy = 'copy';

    /** @return list<string> */
    public static function bulkValues(): array
    {
        return [self::Pause->value, self::Extend->value, self::Close->value, self::Archive->value];
    }

    public function supports(string $state): bool
    {
        return match ($this) {
            self::Pause => in_array($state, ['active', 'paused'], true),
            self::Close => in_array($state, ['active', 'paused', 'expired', 'closed'], true),
            self::Extend => in_array($state, ['active', 'paused', 'expired', 'closed'], true),
            self::Publish => ! in_array($state, ['archived', 'expired'], true),
            self::Archive, self::Copy => true,
        };
    }

    public function visibleFor(string $state): bool
    {
        return $this->supports($state) && $state !== match ($this) {
            self::Pause => 'paused',
            self::Close => 'closed',
            self::Publish => 'active',
            self::Archive => 'archived',
            default => '',
        };
    }
}
