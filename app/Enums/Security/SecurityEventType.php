<?php

namespace App\Enums\Security;

/**
 * Stable event identifiers for authentication and account access.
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
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case TwoFactorRecoveryChanged = 'two_factor_recovery_changed';
}
