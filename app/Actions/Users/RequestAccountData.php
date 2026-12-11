<?php

namespace App\Actions\Users;

use App\Enums\Users\PrivacyRequestKind;
use App\Enums\Users\PrivacyRequestStatus;
use App\Models\Users\CandidatePrivacyRequest;
use App\Models\Users\User;
use App\Queries\Users\PrivacyRequests;
use Illuminate\Support\Facades\DB;
use stdClass;

final class RequestAccountData
{
    /** @return array{stdClass, bool} */
    public function handle(User $user, PrivacyRequestKind $kind): array
    {
        return DB::transaction(function () use ($user, $kind): array {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($account->isBlocked() || ! $account->isSeeker(), 403);
            $identity = ['user_id' => $account->id, 'kind' => $kind->value, 'status' => PrivacyRequestStatus::Pending->value];
            $created = CandidatePrivacyRequest::query()->insertOrIgnore([
                ...$identity, 'created_at' => now(), 'updated_at' => now(),
            ]) === 1;

            $request = CandidatePrivacyRequest::query()->where($identity)->firstOrFail(PrivacyRequests::FIELDS);

            return [(object) $request->getRawOriginal(), $created];
        }, attempts: 3);
    }
}
