<?php

namespace Tests\Feature;

use App\Models\JobCategories\Category;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\JobCategories\JobType;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_regression_seeder_runs_and_every_company_is_owned_by_an_employer(): void
    {
        $this->seed();

        $this->assertSame(21, Company::count());
        $owners = User::whereIn('id', Company::pluck('user_id'))->pluck('role');
        $this->assertCount(21, $owners);
        $this->assertSame([\App\Enums\Identity\UserRole::Employer], $owners->unique()->values()->all());
        $this->assertSame(0, User::where('role', 'seeker')->has('company')->count());
    }

    public function test_seeder_creates_the_test_accounts_and_reference_data(): void
    {
        $this->seed();

        $employer = User::where('email', 'employer@example.com')->firstOrFail();
        $this->assertSame(\App\Enums\Identity\UserRole::Employer, $employer->role);
        $this->assertTrue(Hash::check('password', $employer->password));
        $this->assertSame('tech-corp', $employer->company->slug);
        $this->assertSame(5, $employer->company->jobs()->count());

        $seeker = User::where('email', 'seeker@example.com')->firstOrFail();
        $this->assertSame(\App\Enums\Identity\UserRole::Seeker, $seeker->role);
        $this->assertTrue(Hash::check('password', $seeker->password));
        $this->assertEqualsCanonicalizing(['PHP', 'Laravel', 'Vue.js'], $seeker->skills->pluck('name')->all());
        $this->assertNull($seeker->company);

        $this->assertSame(5, JobType::count());
        $this->assertSame(8, Category::count());
        $this->assertSame(15, Skill::count());
        $this->assertSame(11, User::where('role', 'seeker')->count());
        $this->assertSame(0, User::where('role', 'seeker')->doesntHave('skills')->count());

        $jobs = JobListing::count();
        $this->assertGreaterThanOrEqual(5 + 20 * 2, $jobs);
        $this->assertLessThanOrEqual(5 + 20 * 6, $jobs);
        $this->assertSame(0, JobListing::doesntHave('skills')->count());
        $this->assertSame($jobs, JobListing::active()->count());
    }
}
