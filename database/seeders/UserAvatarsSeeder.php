<?php

namespace Database\Seeders;

use App\Actions\Avatars\AssignInitialAvatars;
use App\Models\Users\User;
use Database\Seeders\Support\InitialAccounts;
use Illuminate\Database\Seeder;

final class UserAvatarsSeeder extends Seeder
{
    /** @param list<int> $accountIds */
    public function run(AssignInitialAvatars $assign, array $accountIds = []): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $emails = [
            ...InitialAccounts::employers(), ...InitialAccounts::candidates(), InitialAccounts::credentials('admin')['email'],
            ...array_map(fn (string $role) => $role.'@jobboard.test', [
                'moderator', 'translator', 'reviewer', 'hr-manager', 'recruiter', 'hiring-manager', 'interviewer', 'employee',
            ]),
        ];
        $assign(User::query()->whereIn('email', $emails)->orWhereIn('id', $accountIds));
    }
}
