<?php

namespace App\Services\Settings;

use App\Models\Settings\UserSetting;
use App\Models\Users\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class AccountSettings
{
    public const CANDIDATE_FIELDS = ['notify_application_updates', 'notify_messages'];

    public function read(User $user): array
    {
        return $this->visible($user, UserSetting::resolve($user));
    }

    public function update(User $user, array $data): array
    {
        $settings = DB::transaction(fn () => UserSetting::store($user, $data), attempts: 3);

        return $this->visible($user, $settings);
    }

    private function visible(User $user, array $settings): array
    {
        return $user->isSeeker() ? Arr::only($settings, self::CANDIDATE_FIELDS) : $settings;
    }
}
