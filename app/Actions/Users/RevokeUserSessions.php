<?php

namespace App\Actions\Users;

use App\Enums\Security\SecurityEventType;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Identity\BrowserSessions;
use App\Services\Security\SecurityEventRecorder;
use App\Services\Users\UserAdministration;

final readonly class RevokeUserSessions
{
    public function __construct(
        private UserAdministration $administration,
        private BrowserSessions $sessions,
        private AuditLogger $audit,
        private SecurityEventRecorder $security,
    ) {}

    public function handle(User $actor, User $target): void
    {
        $this->administration->withTarget($actor, $target, function (User $account) use ($actor): void {
            $this->audit->record('user.revoke_sessions', $account, $this->sessions->revokeAll($account));
            $this->security->record(SecurityEventType::TokenRevoked, $account, meta: ['administrator_id' => $actor->id]);
        });
    }
}
