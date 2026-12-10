<?php

namespace App\Actions\Users;

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\UserRole;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Identity\BrowserSessions;
use App\Services\Users\AdminUsers;
use App\Services\Users\UserAdministration;
use Illuminate\Validation\ValidationException;

final readonly class ChangeUserRole
{
    public function __construct(
        private UserAdministration $administration,
        private AdminUsers $users,
        private BrowserSessions $sessions,
        private AuditLogger $audit,
    ) {}

    public function handle(User $actor, User $target, Cabinet $role, ?AdminLevel $level): void
    {
        $this->administration->withTarget($actor, $target, function (User $account) use ($role, $level): void {
            $previousRole = $account->cabinetType();
            $previousLevel = $account->admin_level;
            $nextLevel = $role === Cabinet::Admin ? $level : null;
            if ($previousRole === $role && $previousLevel === $nextLevel) {
                return;
            }

            if ($nextLevel !== AdminLevel::Owner) {
                $this->administration->requireAnotherActiveOwner($account);
            }
            if ($role !== Cabinet::Employer && $account->company()->exists()) {
                throw ValidationException::withMessages(['role' => [__('jobboard_validation.active_assignments')]]);
            }
            if ($role === Cabinet::Candidate && $this->users->linkedCompanies($account) !== []) {
                throw ValidationException::withMessages(['role' => [__('jobboard_validation.active_assignments')]]);
            }

            $account->forceFill([
                'is_admin' => $role === Cabinet::Admin,
                'admin_level' => $nextLevel,
                'role' => match ($role) {
                    Cabinet::Admin => $account->role,
                    Cabinet::Candidate => UserRole::Seeker,
                    Cabinet::Employer => UserRole::Employer,
                },
            ])->save();
            $this->audit->record('user.role', $account, [
                'before' => ['role' => $previousRole?->value ?? '', 'level' => $previousLevel?->value],
                'after' => ['role' => $role->value, 'level' => $nextLevel?->value],
                ...$this->sessions->revokeAll($account),
            ]);
        }, changesRole: true);
    }
}
