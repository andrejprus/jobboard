<?php

namespace App\Enums\Settings;

enum ProfileAudience: string
{
    case Public = 'public';
    case VerifiedEmployers = 'verified_employers';
    case ApplicationsOnly = 'applications_only';
    case Private = 'private';
    case LegacyEmployers = 'employers';
    case LegacyVerified = 'verified';
    case LegacyApplied = 'applied';
    case Inherit = 'inherit';

    /** @return list<self> */
    public static function profileCases(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $case): bool => $case !== self::Inherit));
    }

    /** @return list<self> */
    public static function fieldCases(bool $resume): array
    {
        return [
            self::Inherit,
            ...($resume ? [] : [self::Public]),
            self::VerifiedEmployers,
            self::ApplicationsOnly,
            self::Private,
        ];
    }
}
