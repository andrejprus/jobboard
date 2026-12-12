<?php

namespace Tests\Feature;

use App\Enums\Identity\UserRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\Users\User;
use App\Services\JobCategories\LpkDataset;
use App\Support\Settings\SystemSeedCatalog;
use Database\Seeders\DevelopmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\UsesGeographySeedFixture;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;
    use UsesGeographySeedFixture;

    public function test_regression_seeder_runs_and_every_company_is_owned_by_an_employer(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(DevelopmentSeeder::class);

        $this->assertSame(222, Company::count());
        $owners = User::whereIn('id', Company::pluck('user_id'))->pluck('role');
        $this->assertCount(222, $owners);
        $this->assertSame([UserRole::Employer], $owners->unique()->values()->all());
        $this->assertSame(0, User::where('role', 'seeker')->has('company')->count());
    }

    public function test_seeder_creates_the_test_accounts_and_reference_data(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(DevelopmentSeeder::class);

        $employer = User::where('email', 'employer@example.com')->firstOrFail();
        $this->assertSame(UserRole::Employer, $employer->role);
        $this->assertTrue(Hash::check('password', $employer->password));
        $this->assertSame('tech-corp', $employer->company->slug);
        $this->assertSame(5, $employer->company->jobs()->count());

        $seeker = User::where('email', 'seeker@example.com')->firstOrFail();
        $this->assertSame(UserRole::Seeker, $seeker->role);
        $this->assertTrue(Hash::check('password', $seeker->password));
        $this->assertEqualsCanonicalizing(['PHP', 'Laravel', 'Vue.js'], $seeker->skills->pluck('name')->all());
        $this->assertNull($seeker->company);

        $this->assertSame([], array_values(array_diff(array_keys(SystemSeedCatalog::references()['employment_types']), JobType::pluck('slug')->all())));
        $editorialCategories = array_map(fn (string $row) => explode('|', $row, 2)[0],
            file(database_path('data/occupations/jobboard-branches.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $this->assertCount(65, $editorialCategories);
        $this->assertEqualsCanonicalizing(array_values(array_unique([
            ...array_keys(SystemSeedCatalog::references()['categories']),
            ...$editorialCategories,
            ...array_keys(LpkDataset::read([])->rows['categories']),
        ])), Category::pluck('slug')->all());
        $this->assertSame(15, Skill::count());
        $accountFixtures = User::candidates()->where('email', 'not like', 'portfolio-candidate-%@demo.jobboard.test');
        $this->assertSame(12, (clone $accountFixtures)->count());
        $this->assertSame(0, $accountFixtures->doesntHave('skills')->count());

        $baselineJobs = JobListing::query()->whereHas('company.user', fn ($user) => $user->where('email', 'not like', '%@companies.demo.jobboard.test'));
        $jobs = (clone $baselineJobs)->count();
        $this->assertGreaterThanOrEqual(6 + 20 * 2, $jobs);
        $this->assertLessThanOrEqual(6 + 20 * 6, $jobs);
        $this->assertSame(0, (clone $baselineJobs)->doesntHave('skills')->count());
        $this->assertSame($jobs, $baselineJobs->active()->count());
    }

    public function test_development_reseed_keeps_demo_team_members_and_job_ids(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(DevelopmentSeeder::class);
        $members = CompanyMember::query()->orderBy('id')->pluck('id')->all();
        $jobs = JobListing::query()->orderBy('id')->pluck('id')->all();
        $this->assertNotEmpty($members);

        $this->seed(DevelopmentSeeder::class);

        $this->assertSame($members, CompanyMember::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame($jobs, JobListing::query()->orderBy('id')->pluck('id')->all());
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
    }
}
