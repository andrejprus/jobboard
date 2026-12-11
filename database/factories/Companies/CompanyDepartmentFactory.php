<?php

namespace Database\Factories\Companies;

use App\Models\Companies\Company;
use App\Models\Jobs\JobFormDepartment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobFormDepartment> */
final class CompanyDepartmentFactory extends Factory
{
    protected $model = JobFormDepartment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => ucfirst($this->faker->unique()->word()).' operations',
            'description' => 'A fictional team with a documented scope of work.',
            'icon' => 'tabler:users-group',
            'is_active' => true,
            'is_public' => true,
        ];
    }

    public function childOf(JobFormDepartment $department): self
    {
        return $this->state(fn () => ['company_id' => $department->company_id, 'parent_id' => $department->getKey()]);
    }
}
