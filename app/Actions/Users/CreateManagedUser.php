<?php

namespace App\Actions\Users;

use App\Actions\CandidateProfiles\CreateCandidateProfile;
use App\Data\Users\ManagedAccountFields;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\UserRole;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\CandidatePrivacy;
use App\Support\Identity\AccountEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CreateManagedUser
{
    public function __construct(private CreateCandidateProfile $createProfile, private SaveManagedProfile $profile, private AuditLogger $audit) {}

    public function handle(User $actor, ManagedAccountFields $fields, Cabinet $role): User
    {
        abort_if($role === Cabinet::Admin, 403);
        $email = $fields->identity['email'];
        // The mailbox owner sets a password via recovery. Do not grant consent on their behalf.
        $passwordHash = Hash::make(Str::random(64));

        try {
            return DB::transaction(function () use ($actor, $fields, $email, $role, $passwordHash): User {
                $administrator = User::query()->lockForUpdate()->findOrFail($actor->id);
                abort_if($administrator->isBlocked(), 403);
                Gate::forUser($administrator)->authorize('admin.users');
                Gate::forUser($administrator)->authorize('admin.users.roles');

                if (AccountEmail::query($email)->exists()) {
                    throw ValidationException::withMessages(['email' => __('jobboard_validation.duplicate_email')]);
                }
                $account = new User([
                    'email' => $email,
                    'password' => $passwordHash,
                    'role' => $role === Cabinet::Candidate ? UserRole::Seeker : UserRole::Employer,
                ]);
                $account->forceFill($fields->identity)->save();
                if ($role === Cabinet::Candidate) {
                    ($this->createProfile)($account);
                    CandidatePrivacy::update($account, ['profile_visibility' => false, 'recommendations_enabled' => false]);
                }
                if ($fields->profile) {
                    $this->profile->handle($account, $fields);
                }
                $this->audit->record('user.created', $account, ['role' => $role->value]);

                return $account;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $error) {
            if (! AccountEmail::query($email)->exists()) {
                throw $error;
            }

            throw ValidationException::withMessages(['email' => __('jobboard_validation.duplicate_email')]);
        }
    }
}
