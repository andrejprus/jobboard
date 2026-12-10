<?php

namespace App\Enums\Identity;

enum DeviceTokenAbility: string
{
    case AccountRead = 'account:read';
    case CandidateRead = 'candidate:read';
    case CandidateWrite = 'candidate:write';
    case EmployerRead = 'employer:read';
    case EmployerWrite = 'employer:write';
    case AdminRead = 'admin:read';
    case AdminWrite = 'admin:write';

    public static function forCabinet(?Cabinet $cabinet, bool $writes): ?self
    {
        return match ($cabinet) {
            Cabinet::Candidate => $writes ? self::CandidateWrite : self::CandidateRead,
            Cabinet::Employer => $writes ? self::EmployerWrite : self::EmployerRead,
            Cabinet::Admin => $writes ? self::AdminWrite : self::AdminRead,
            null => null,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
