<?php

namespace App\Actions\Users;

use App\Data\Users\PrivacyRequestReceipt;
use App\Enums\Users\PrivacyRequestKind;
use App\Enums\Users\PrivacyRequestStatus;
use App\Exceptions\ApiProblem;
use App\Models\Applications\ApplicationWriteRequest;
use App\Models\Favorites\CandidateFavorite;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeGrant;
use App\Models\Resumes\ResumeWriteRequest;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\CandidatePrivacyRequest;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Identity\BrowserSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final readonly class DeleteCandidateAccount
{
    public function __construct(private BrowserSessions $sessions, private AuditLogger $audit) {}

    public function handle(User $actor, int $requestId, string $justification, ?User $target = null): PrivacyRequestReceipt
    {
        return DB::transaction(function () use ($actor, $requestId, $justification, $target): PrivacyRequestReceipt {
            $administrator = User::query()->findOrFail($actor->id);
            abort_if($administrator->isBlocked(), 403);
            Gate::forUser($administrator)->authorize('admin.users.delete');

            $request = CandidatePrivacyRequest::query()->where([
                'id' => $requestId, 'kind' => PrivacyRequestKind::Deletion->value,
            ]);
            if ($target !== null) {
                abort_if($administrator->is($target) || $target->isAdmin(), 403);
                $request->where('user_id', $target->id);
            }
            $review = $request->lockForUpdate()->firstOrFail();
            $currentStatus = PrivacyRequestStatus::tryFrom($review->status);
            $receipt = new PrivacyRequestReceipt($requestId, PrivacyRequestKind::Deletion, PrivacyRequestStatus::Completed);
            if ($currentStatus === PrivacyRequestStatus::Completed) {
                return $receipt;
            }
            ApiProblem::unless($currentStatus?->canTransitionTo(PrivacyRequestStatus::Completed) === true,
                409, 'admin_validation.deletion_requires_approval');

            $account = User::query()->lockForUpdate()->findOrFail($review->user_id);
            ApiProblem::unless($account->isSeeker(), 409, 'admin_validation.deletion_requires_candidate');

            $now = now();
            $claimed = $request->where('status', PrivacyRequestStatus::Approved->value)->update([
                'status' => PrivacyRequestStatus::Completed->value, 'updated_at' => $now,
            ]);
            ApiProblem::unless($claimed === 1, 409, 'admin_validation.privacy_request_already_resolved');
            if ($account->account_deleted_at !== null) {
                return $receipt;
            }

            Password::deleteToken($account);
            $revoked = $this->sessions->revokeAll($account);
            $this->erasePrivateWorkspace($account);
            $account->forceFill([
                'name' => Str::limit(__('admin_validation.deleted_account_name'), 150, ''),
                'email' => 'deleted-'.$account->id.'-'.Str::random(24).'@account.invalid',
                'password' => Str::random(48), 'remember_token' => null, 'email_verified_at' => null,
                'first_name' => null, 'last_name' => null, 'preferred_locale' => null, 'country_code' => null,
                'marketing_opt_in' => false, 'terms_accepted_at' => null, 'terms_version' => null, 'last_login_at' => null,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null,
                'two_factor_confirmed_at' => null, 'two_factor_version' => null,
                'blocked_at' => $account->blocked_at ?? $now, 'blocked_reason' => null, 'account_deleted_at' => $now,
            ])->save();
            $this->audit->recordSensitive('user.account_deleted', $account, $justification, [
                'request_id' => $requestId, ...$revoked,
            ]);

            return $receipt;
        }, attempts: 5);
    }

    private function erasePrivateWorkspace(User $account): void
    {
        $account->careerProfile()->delete();
        $account->careerEntries()->delete();
        $account->settings()->delete();
        $account->skills()->detach();

        foreach ([CandidateFavorite::class, SavedSearch::class, CabinetNotification::class, CandidateActivityEvent::class, ResumeWriteRequest::class] as $privateRecord) {
            $privateRecord::query()->where('user_id', $account->id)->delete();
        }

        ApplicationWriteRequest::query()->whereRelation('application', 'user_id', $account->id)->delete();

        ResumeGrant::query()->whereHas('version.resume', fn ($resume) => $resume->withTrashed()->where('user_id', $account->id))->delete();
        Resume::query()->where('user_id', $account->id)->update([
            'visibility' => 'private', 'is_primary' => false, 'deleted_at' => now(),
        ]);
    }
}
