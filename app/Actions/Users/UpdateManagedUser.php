<?php

namespace App\Actions\Users;

use App\Data\Users\ManagedAccountFields;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Identity\BrowserSessions;
use App\Services\Users\UserAdministration;
use App\Support\Identity\AccountEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class UpdateManagedUser
{
    public function __construct(
        private UserAdministration $administration,
        private SaveManagedProfile $profile,
        private BrowserSessions $sessions,
        private AuditLogger $audit,
    ) {}

    public function handle(User $actor, User $target, ManagedAccountFields $fields): void
    {
        try {
            $this->administration->withTarget($actor, $target, function (User $account) use ($actor, $fields): void {
                $sensitive = $account->isAdmin() || $fields->changesContacts();
                if ($sensitive) {
                    abort_unless($fields->justification !== null, 403);
                    Gate::forUser($actor->fresh())->authorize('admin.pii');
                }

                $identity = $fields->identity;
                $email = $identity['email'] ?? null;
                unset($identity['email']);
                $account->forceFill($identity);
                $revoked = [];
                if ($email !== null && $email !== AccountEmail::normalize($account->email)) {
                    $revoked = $this->changeEmail($account, $email);
                }

                $profileChanged = $this->profile->handle($account, $fields);
                if (! $account->isDirty() && ! $profileChanged) {
                    return;
                }
                $account->save();
                $meta = [
                    'fields' => [...array_keys($fields->identity), ...array_keys($fields->profile)],
                    ...$revoked,
                ];
                if ($sensitive) {
                    $this->audit->recordSensitive('user.updated', $account, $fields->justification, $meta);
                } else {
                    $renamed = ! $fields->profile && ! array_diff(array_keys($fields->identity), ['first_name', 'last_name', 'name']);
                    $this->audit->record($renamed ? 'user.renamed' : 'user.updated', $account, $meta);
                }
            }, changesRole: true);
        } catch (UniqueConstraintViolationException $error) {
            if (isset($fields->identity['email']) && AccountEmail::query($fields->identity['email'])->whereKeyNot($target->id)->exists()) {
                throw ValidationException::withMessages(['email' => __('jobboard_validation.duplicate_email')]);
            }
            throw $error;
        }
    }

    private function changeEmail(User $account, string $email): array
    {
        if (AccountEmail::query($email)->whereKeyNot($account->id)->exists()) {
            throw ValidationException::withMessages(['email' => __('jobboard_validation.duplicate_email')]);
        }

        Password::deleteToken($account);
        $account->forceFill([
            'email' => $email, 'email_verified_at' => null, 'marketing_opt_in' => false,
            'remember_token' => null, 'two_factor_version' => Str::random(32),
        ]);
        Password::deleteToken($account);

        return $this->sessions->revokeAll($account);
    }
}
