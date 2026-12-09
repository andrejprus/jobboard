<?php

namespace Database\Seeders;

use App\Models\Users\User;
use Illuminate\Database\Seeder;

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

        User::factory()->admin()->create([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);
    }
}
