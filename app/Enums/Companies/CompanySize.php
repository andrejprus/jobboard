<?php

namespace App\Enums\Companies;

enum CompanySize: string
{
    case Solo = 'solo';
    case Micro = 'micro';
    case Small = 'small';
    case Medium = 'medium';
    case Large = 'large';
    case Enterprise = 'enterprise';
    case GlobalEnterprise = 'global_enterprise';

    case UnderTen = '0-9';
    case TenToFortyNine = '10-49';
    case FiftyToTwoHundredFortyNine = '50-249';
    case AtLeastTwoHundredFifty = '250-plus';

    /** @return array{int, int}|null */
    public function employeeRange(): ?array
    {
        return match ($this) {
            self::Solo => [1, 1],
            self::Micro => [2, 10],
            self::Small => [11, 50],
            self::Medium => [51, 250],
            self::Large => [251, 1000],
            self::Enterprise => [1001, 5000],
            self::GlobalEnterprise => [5001, 100000000],
            self::UnderTen, self::TenToFortyNine, self::FiftyToTwoHundredFortyNine, self::AtLeastTwoHundredFifty => null,
        };
    }

    public static function forEmployees(?int $employees): ?self
    {
        return match (true) {
            $employees === null || $employees < 1 => null,
            $employees === 1 => self::Solo,
            $employees <= 10 => self::Micro,
            $employees <= 50 => self::Small,
            $employees <= 250 => self::Medium,
            $employees <= 1000 => self::Large,
            $employees <= 5000 => self::Enterprise,
            default => self::GlobalEnterprise,
        };
    }

    public static function code(?string $size): ?string
    {
        return $size === null ? null : self::tryFrom($size)?->value;
    }
}
