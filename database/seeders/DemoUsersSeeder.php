<?php

namespace Database\Seeders;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\Identity\AdminLevel;
use App\Models\Companies\Company;
use App\Models\Users\User;
use Database\Factories\Users\UserFactory;
use Illuminate\Database\Seeder;

final class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->call(AdminSeeder::class);

        foreach ([
            'moderator' => AdminLevel::Moderator,
            'translator' => AdminLevel::Translator,
            'reviewer' => AdminLevel::TranslationReviewer,
        ] as $name => $level) {
            $this->create($name.'@demo.jobboard.test', 'Demo '.ucfirst($name), User::factory()->admin($level));
        }

        $company = Company::query()->where('slug', 'tech-corp')->with('user')->first();
        if (! $company?->user?->is_demo) {
            return;
        }

        foreach ([
            'hr-manager' => TeamMemberRole::HrManager,
            'recruiter' => TeamMemberRole::Recruiter,
            'hiring-manager' => TeamMemberRole::HiringManager,
            'interviewer' => TeamMemberRole::Interviewer,
            'employee' => TeamMemberRole::Viewer,
        ] as $name => $role) {
            $person = $this->create($name.'@demo.jobboard.test', 'Demo '.ucwords(str_replace('-', ' ', $name)), User::factory()->employer());
            if ($person->is_demo) {
                $company->members()->firstOrCreate(['user_id' => $person->id], [
                    'role' => $role, 'permissions' => [], 'active' => true, 'joined_at' => now(),
                ]);
            }
        }
    }

    private function create(string $email, string $name, UserFactory $factory): User
    {
        return User::unguarded(fn () => User::query()->firstOrCreate(
            ['email' => $email], $factory->demo()->raw(['name' => $name, 'email' => $email]),
        ));
    }
}
