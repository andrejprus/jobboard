<?php

namespace App\Support\Cabinets;

/**
 * `security_events.type`. `Lockout` is reserved for login throttling, which the application does not have yet.
 */
enum SecurityEventType: string
{
    case LoginSucceeded = 'login_succeeded';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
    case AccountBlocked = 'account_blocked';
    case AccountUnblocked = 'account_unblocked';
    case TokenCreated = 'token_created';
    case TokenRevoked = 'token_revoked';
    case Lockout = 'lockout';
}
