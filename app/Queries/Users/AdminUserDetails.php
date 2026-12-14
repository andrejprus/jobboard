<?php

namespace App\Queries\Users;

use App\Models\Geography\Country;
use App\Models\Users\User;
use App\Queries\Audit\AdminHistory;
use App\Services\Users\AdminUsers;

final class AdminUserDetails
{
    public function __construct(private readonly AdminUsers $users, private readonly PrivacyRequests $privacy) {}

    public function __invoke(User $user): array
    {
        $user = $this->users->catalog([])->whereKey($user->id)->firstOrFail();

        return [
            'user' => $user,
            'country' => $user->country_code ? Country::query()->where('code', $user->country_code)->first(['name', 'labels']) : null,
            'history' => AdminHistory::for($user, ['user', 'candidate']),
            'companies' => $this->users->linkedCompanies($user),
            'active_sessions' => $this->users->sessionSummary($user),
            'privacy_requests' => $this->privacy->recent($user->id),
        ];
    }
}
