<?php

namespace App\Enums\CompanyTeams;

enum CompanyInvitationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Expired = 'expired';
    case Revoked = 'revoked';

    public function isTerminal(): bool
    {
        return $this !== self::Pending;
    }
}
