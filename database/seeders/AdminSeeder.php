<?php

namespace Database\Seeders;

use App\Models\Users\User;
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

        $credentials = config('identity.development_sign_in.admin');
        $email = $credentials['email'];
        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        try {
            User::factory()->admin()->demo()->create(['name' => 'Test Admin', ...$credentials]);
        } catch (UniqueConstraintViolationException $exception) {
            if (User::query()->where('email', $email)->doesntExist()) {
                throw $exception;
            }
        }
    }
}
