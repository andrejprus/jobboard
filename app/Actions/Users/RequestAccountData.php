<?php

namespace App\Actions\Users;

use App\Enums\Users\PrivacyRequestKind;
use App\Enums\Users\PrivacyRequestStatus;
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
            $created = DB::table('candidate_privacy_requests')->insertOrIgnore([
                ...$identity, 'created_at' => now(), 'updated_at' => now(),
            ]) === 1;

            return [DB::table('candidate_privacy_requests')->where($identity)->firstOrFail(PrivacyRequests::FIELDS), $created];
        }, attempts: 3);
    }
}
