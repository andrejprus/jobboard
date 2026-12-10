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

    /** @return list<self> */
    public static function bulkCases(): array
    {
        return [self::Pause, self::Extend, self::Close, self::Archive];
    }

    public function supports(JobLifecycle $state): bool
    {
        return match ($this) {
            self::Pause => in_array($state, [JobLifecycle::Active, JobLifecycle::Paused], true),
            self::Close, self::Extend => in_array($state, [JobLifecycle::Active, JobLifecycle::Paused, JobLifecycle::Expired, JobLifecycle::Closed], true),
            self::Publish => ! $state->isTerminal() && $state !== JobLifecycle::Expired,
            self::Archive, self::Copy => true,
        };
    }

    public function visibleFor(JobLifecycle $state): bool
    {
        return $this->supports($state) && $state !== match ($this) {
            self::Pause => JobLifecycle::Paused,
            self::Close => JobLifecycle::Closed,
            self::Publish => JobLifecycle::Active,
            self::Archive => JobLifecycle::Archived,
            default => null,
        };
    }
}
