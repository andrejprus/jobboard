<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\UsesGeographySeedFixture;
use Tests\TestCase;

class AdminProvisioningTest extends TestCase
{
    use RefreshDatabase;
    use UsesGeographySeedFixture;

    private const PASSWORD = 'a-long-secret-password';

    public function test_the_command_creates_an_owner_admin_with_a_password_option(): void
    {
        $this->artisan('admin:create', ['email' => 'boss@example.com', 'name' => 'Big Boss', '--password' => self::PASSWORD])
            ->expectsOutputToContain('Administrator boss@example.com created with level owner.')
            ->assertSuccessful();

        $admin = User::where('email', 'boss@example.com')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertSame('admin', $admin->cabinet());
        $this->assertSame('owner', $admin->admin_level->value);
        $this->assertSame('Big Boss', $admin->name);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
        $this->assertNull($admin->company);
        $this->assertSame(0, $admin->applications()->count());

        $log = AuditLog::sole();
        $this->assertSame('admin.created', $log->action);
        $this->assertSame($admin->id, $log->subject_id);
        $this->assertNull($log->actor_id);
        $this->assertSame(['via' => 'artisan', 'level' => 'owner'], $log->meta);
        $this->assertStringNotContainsString(self::PASSWORD, json_encode($log->toArray()));
    }

    public function test_the_name_defaults_and_the_level_can_be_chosen(): void
    {
        $this->artisan('admin:create', ['email' => 'tech@example.com', '--level' => 'technical', '--password' => self::PASSWORD])->assertSuccessful();

        $admin = User::where('email', 'tech@example.com')->firstOrFail();
        $this->assertSame('Administrator', $admin->name);
        $this->assertSame('technical', $admin->admin_level->value);
    }

    public function test_the_command_prompts_for_a_hidden_password_with_confirmation(): void
    {
        $this->artisan('admin:create', ['email' => 'prompt@example.com'])
            ->expectsQuestion('Password', self::PASSWORD)
            ->expectsQuestion('Confirm password', 'a-different-password')
            ->expectsOutputToContain('The passwords do not match.')
            ->expectsQuestion('Password', self::PASSWORD)
            ->expectsQuestion('Confirm password', self::PASSWORD)
            ->assertSuccessful();

        $this->assertTrue(Hash::check(self::PASSWORD, User::where('email', 'prompt@example.com')->firstOrFail()->password));
    }

    public function test_the_command_fails_without_a_password_when_not_interactive(): void
    {
        $this->artisan('admin:create', ['email' => 'nopass@example.com', '--no-interaction' => true])
            ->expectsOutputToContain('No password given')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 0);
    }

    public function test_the_command_refuses_duplicates_bad_emails_bad_levels_and_short_passwords(): void
    {
        $this->seeker(['email' => 'taken@example.com']);

        $this->artisan('admin:create', ['email' => 'taken@example.com', '--password' => self::PASSWORD])->assertFailed();
        $this->artisan('admin:create', ['email' => 'not-an-email', '--password' => self::PASSWORD])->assertFailed();
        $this->artisan('admin:create', ['email' => 'level@example.com', '--level' => 'god', '--password' => self::PASSWORD])->assertFailed();
        $this->artisan('admin:create', ['email' => 'short@example.com', '--password' => 'short-pass'])
            ->expectsOutputToContain('at least 12 characters')
            ->assertFailed();

        $this->assertDatabaseCount(User::class, 1);
        $this->assertDatabaseCount(AuditLog::class, 0);
        $this->assertSame(0, User::where('is_admin', true)->count());
    }

    public function test_the_password_minimum_is_relaxed_to_eight_characters_only_in_the_local_environment(): void
    {
        $this->artisan('admin:create', ['email' => 'short@example.com', '--password' => 'sevenxx'])->assertFailed();

        $this->app['env'] = 'local';
        $this->artisan('admin:create', ['email' => 'local@example.com', '--password' => 'eight-ch'])->assertSuccessful();
        $this->artisan('admin:create', ['email' => 'local2@example.com', '--password' => 'sevenxx'])->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('admin:create', ['email' => 'prod@example.com', '--password' => 'eleven-char'])->assertFailed();
        $this->artisan('admin:create', ['email' => 'prod@example.com', '--password' => 'twelve-chars'])->assertSuccessful();

        $this->assertEqualsCanonicalizing(['local@example.com', 'prod@example.com'], User::where('is_admin', true)->pluck('email')->all());
    }

    public function test_the_seeder_creates_the_development_admin_in_local_and_testing_only(): void
    {
        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertSame('owner', $admin->admin_level->value);
        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertNull($admin->company);

        $this->app['env'] = 'local';
        User::where('email', 'admin@example.com')->delete();
        $this->seed(AdminSeeder::class);
        $this->assertSame(1, User::where('is_admin', true)->count());

        foreach (['production', 'staging'] as $environment) {
            $this->app['env'] = $environment;
            User::where('email', 'admin@example.com')->delete();
            (new AdminSeeder)->run();
            $this->assertSame(0, User::where('email', 'admin@example.com')->count(), $environment);
        }
    }

    public function test_the_development_seeder_includes_the_admin_without_disturbing_the_other_accounts(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(DevelopmentSeeder::class);

        $this->assertSame(1, User::where('is_admin', true)->where('admin_level', AdminLevel::Owner)->count());
        $this->assertSame('admin', User::where('email', 'admin@example.com')->firstOrFail()->cabinet());
        $this->assertSame(12, User::candidates()->where('email', 'not like', 'portfolio-candidate-%@demo.jobboard.test')->count());
        $this->assertSame(0, User::where('is_admin', true)->has('company')->count());
    }

    public function test_the_development_admin_seeder_preserves_a_matching_existing_account(): void
    {
        $candidate = $this->seeker(['email' => 'admin@example.com', 'password' => self::PASSWORD]);
        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $candidate->refresh();
        $this->assertDatabaseCount(User::class, 1);
        $this->assertTrue($candidate->isSeeker());
        $this->assertTrue(Hash::check(self::PASSWORD, $candidate->password));
    }

    public function test_the_database_seeder_keeps_non_development_databases_free_of_demo_data(): void
    {
        $this->useGeographySeedFixture();
        foreach (['production', 'staging'] as $environment) {
            $this->app['env'] = $environment;
            (new DatabaseSeeder)->setContainer($this->app)->run();

            $this->assertDatabaseCount(User::class, 0);
            $this->assertDatabaseCount(Company::class, 0);
            $this->assertDatabaseCount(JobListing::class, 0);
        }
    }
}
