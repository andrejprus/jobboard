<?php

namespace Database\Seeders;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\Identity\AdminLevel;
use App\Models\Users\User;
use Database\Seeders\Support\InitialAccounts;
use Illuminate\Database\Seeder;

final class UsersSeeder extends Seeder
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
            InitialAccounts::account($name.'@jobboard.test', User::factory()->admin($level), ucfirst($name));
        }

        $company = InitialAccounts::companies()->where('slug', 'tech-corp')->whereRelation('user', 'email', InitialAccounts::credentials('employer')['email'])->first();
        if (! $company) {
            return;
        }

        foreach ([
            'hr-manager' => TeamMemberRole::HrManager,
            'recruiter' => TeamMemberRole::Recruiter,
            'hiring-manager' => TeamMemberRole::HiringManager,
            'interviewer' => TeamMemberRole::Interviewer,
            'employee' => TeamMemberRole::Viewer,
        ] as $name => $role) {
            $person = InitialAccounts::account($name.'@jobboard.test', User::factory()->employer(), ucwords(str_replace('-', ' ', $name)));
            if ($person->wasRecentlyCreated) {
                $company->members()->firstOrCreate(['user_id' => $person->id], [
                    'role' => $role, 'permissions' => [], 'active' => true, 'joined_at' => now(),
                ]);
            }
        }
    }
}
