<?php

namespace App\Actions\Users;

use App\Enums\Security\SecurityEventType;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Identity\BrowserSessions;
use App\Services\Security\SecurityEventRecorder;
use App\Services\Users\UserAdministration;

final readonly class BlockUser
{
    public function __construct(
        private UserAdministration $administration,
        private BrowserSessions $sessions,
        private AuditLogger $audit,
        private SecurityEventRecorder $security,
    ) {}

    public function handle(User $actor, User $target, string $reason): void
    {
        $this->administration->withTarget($actor, $target, function (User $account) use ($actor, $reason): void {
            $before = $account->isBlocked();
            if ($before && $account->blocked_reason === $reason) {
                return;
            }

            $this->administration->requireAnotherActiveOwner($account);
            $account->forceFill(['blocked_at' => $account->blocked_at ?? now(), 'blocked_reason' => $reason])->save();
            $this->audit->record('user.block', $account, [
                'before_blocked' => $before, 'after_blocked' => true, 'reason' => $reason,
                ...$this->sessions->revokeAll($account),
            ]);
            $this->security->record(SecurityEventType::AccountBlocked, $account, meta: ['administrator_id' => $actor->id]);
        });
    }
}
