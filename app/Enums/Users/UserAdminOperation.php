<?php

namespace App\Enums\Users;

enum UserAdminOperation: string
{
    case Block = 'block';
    case Unblock = 'unblock';
    case ChangeRole = 'role';
    case RevokeSessions = 'revoke_sessions';
    case Notify = 'notify';
}
