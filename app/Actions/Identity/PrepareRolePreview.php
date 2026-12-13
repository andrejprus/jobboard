<?php

namespace App\Actions\Identity;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\UserRole;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Support\Identity\HostedPreview;
use Database\Seeders\JobCategoryTreeSeeder;
use Database\Seeders\SystemLanguagesSeeder;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;

final class PrepareRolePreview
{
    /** @param array<string,array{email:string,password:string}> $accounts */
    public function execute(array $accounts, bool $includeTree = false): void
    {
        if (! app()->bound(HostedPreview::class) || config('database.default') !== 'sqlite'
            || array_keys(config('database.connections')) !== ['sqlite']
            || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('Role preview requires a private in-memory connection.');
        }

        /** @var Migrator $migrator */
        $migrator = app('migrator');
        $migrator->getRepository()->createRepository();
        $migrator->run(database_path('migrations'));
        app(SystemLanguagesSeeder::class)->run();
        if ($includeTree) {
            app()->call([app(JobCategoryTreeSeeder::class), 'run']);
        }

        foreach ($accounts as $role => $account) {
            $user = User::query()->forceCreate([
                'name' => 'Demo '.ucfirst($role), 'email' => $account['email'], 'email_verified_at' => now(),
                'password' => Cache::remember('preview:hash:'.$role, 3600, static fn () => Hash::make($account['password'])),
                'role' => $role === 'candidate' ? UserRole::Seeker : UserRole::Employer,
                'is_admin' => $role === 'admin', 'admin_level' => $role === 'admin' ? AdminLevel::Owner : null,
                'is_demo' => true,
            ]);
            if ($role === 'employer') {
                Company::query()->forceCreate([
                    'user_id' => $user->id, 'name' => 'Demo', 'slug' => 'preview',
                    'company_status' => CompanyStatus::Active, 'verified_at' => now(),
                ]);
            }
        }
    }
}
