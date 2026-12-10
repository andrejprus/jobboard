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

    public static function forCabinet(string $cabinet, bool $writes): ?self
    {
        if (Cabinet::tryFrom($cabinet) === null) {
            return null;
        }

        return self::from($cabinet.($writes ? ':write' : ':read'));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
