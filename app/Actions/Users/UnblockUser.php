<?php

namespace App\Actions\Users;

use App\Enums\Security\SecurityEventType;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Security\SecurityEventRecorder;
use App\Services\Users\UserAdministration;

final readonly class UnblockUser
{
    public function __construct(
        private UserAdministration $administration,
        private AuditLogger $audit,
        private SecurityEventRecorder $security,
    ) {}

    public function handle(User $actor, User $target): void
    {
        $this->administration->withTarget($actor, $target, function (User $account) use ($actor): void {
            if (! $account->isBlocked()) {
                return;
            }

            $account->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
            $this->audit->record('user.unblock', $account, ['before_blocked' => true, 'after_blocked' => false, 'reason' => null]);
            $this->security->record(SecurityEventType::AccountUnblocked, $account, meta: ['administrator_id' => $actor->id]);
        }, allowsSelf: true);
    }
}
