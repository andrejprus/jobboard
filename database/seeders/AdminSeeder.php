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
    private const string EMAIL = 'admin@example.com';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        if (User::query()->where('email', self::EMAIL)->exists()) {
            return;
        }

        try {
            User::factory()->admin()->create([
                'name' => 'Test Admin',
                'email' => self::EMAIL,
                'password' => 'password',
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::query()->where('email', self::EMAIL)->exists()) {
                throw $exception;
            }
        }
    }
}
