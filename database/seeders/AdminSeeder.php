<?php

namespace Database\Seeders;

use App\Models\Users\User;
use Database\Seeders\Support\InitialAccounts;
use Illuminate\Database\Seeder;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * A development administrator (admin@example.com / password, level owner). It only runs in the local and
 * testing environments, so a seeded production database never gets a known-password administrator.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $credentials = InitialAccounts::credentials('admin');
        $email = $credentials['email'];
        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        try {
            User::factory()->admin()->create(['name' => 'Test Admin', ...$credentials]);
        } catch (UniqueConstraintViolationException $exception) {
            if (User::query()->where('email', $email)->doesntExist()) {
                throw $exception;
            }
        }
    }
}
