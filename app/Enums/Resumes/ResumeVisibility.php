<?php

namespace App\Enums\Resumes;

use App\Enums\HasValues;

enum ResumeVisibility: string
{
    use HasValues;

    case Private = 'private';
    case ApplicationsOnly = 'applications_only';
    case Discoverable = 'discoverable';
    case LegacyApplications = 'applications';
    case LegacyShared = 'shared';

    public function canonical(): self
    {
        return match ($this) {
            self::LegacyApplications => self::ApplicationsOnly,
            self::LegacyShared => self::Discoverable,
            default => $this,
        };
    }

    /** @return list<self> */
    public static function canonicalCases(): array
    {
        return [self::Private, self::ApplicationsOnly, self::Discoverable];
    }

    /** @return list<self> */
    public static function shareableCases(): array
    {
        return [self::Discoverable, self::LegacyShared];
    }

    public function isShareable(): bool
    {
        return $this->canonical() === self::Discoverable;
    }
}
