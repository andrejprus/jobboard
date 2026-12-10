<?php

namespace Database\Factories\CompanyTeams;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyMember> */
class CompanyMemberFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'user_id' => User::factory()->employer(),
            'role' => TeamMemberRole::Recruiter->value,
            'permissions' => [],
            'active' => true,
            'joined_at' => now(),
        ];
    }
}
