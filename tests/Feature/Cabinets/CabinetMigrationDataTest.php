<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Notifications\NotificationCategory;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Applies and reverts the cabinet migrations on a POPULATED database. It deliberately does not use RefreshDatabase:
 * that wraps every test in a transaction, and `PRAGMA foreign_keys = OFF` (needed by down()) is ignored inside one.
 */
class CabinetMigrationDataTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return list<string>
     */
    private function ownMigrations(): array
    {
        $migrations = array_map(fn (string $path) => basename($path, '.php'), glob(database_path('migrations/*.php')));

        return array_values(array_filter($migrations, fn (string $migration) => $migration >= '2026_12_20_000000'));
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];
        foreach (DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' and name not in ('migrations')") as $table) {
            $counts[$table->name] = DB::table($table->name)->count();
        }
        ksort($counts);

        return $counts;
    }

    private function populate(): void
    {
        $employer = $this->employer();
        $seeker = $this->seeker();
        $skill = Skill::factory()->create();
        $jobs = JobListing::factory()->count(3)->for($employer->company)->create();
        $jobs->each(fn (JobListing $job) => $job->skills()->attach($skill));
        $seeker->skills()->attach($skill);
        Application::factory()->create(['job_id' => $jobs[0]->id, 'user_id' => $seeker->id]);
        $conversation = Conversation::factory()->create(['employer_id' => $employer->id, 'seeker_id' => $seeker->id, 'job_listing_id' => $jobs[1]->id]);
        Message::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $employer->id]);
    }

    private function rollbackOwnMigrations(): void
    {
        $this->artisan('migrate:rollback', ['--step' => count($this->ownMigrations()), '--force' => true])->assertSuccessful();
    }

    public function test_categorizing_notifications_keeps_existing_content_ids_and_read_state(): void
    {
        $migration = require database_path('migrations/2026_12_24_030400_categorize_cabinet_notifications.php');
        $migration->down();
        $owner = $this->employer();
        $readAt = '2026-01-02 12:15:00';
        $notice = ['user_id' => $owner->id, 'title' => 'Account update', 'message' => 'Review your account.', 'read_at' => $readAt];
        $id = DB::table('cabinet_notifications')->insertGetId($notice);

        $migration->up();

        $this->assertDatabaseHas('cabinet_notifications', $notice + [
            'id' => $id,
            'category' => NotificationCategory::System->value,
            'company_id' => null,
            'related_id' => null,
        ]);
        $this->assertTrue(Schema::hasIndex('cabinet_notifications', ['user_id', 'category', 'id']));
        $this->assertSame([], DB::select('pragma foreign_key_check'));
    }

    public function test_applying_the_migrations_keeps_every_row_constraint_and_trigger(): void
    {
        $this->assertContains('2026_12_20_000800_create_reports_table', $this->ownMigrations());
        $this->rollbackOwnMigrations();
        $this->assertFalse(Schema::hasTable('reports'));
        $this->assertFalse(Schema::hasColumn('users', 'is_admin'));
        $this->assertFalse(Schema::hasColumn('job_listings', 'moderated_by'));

        $this->populate();
        DB::statement('create trigger probe_trigger after insert on job_listings begin select 1; end');
        $before = $this->rowCounts();
        $tableSql = fn (string $table) => DB::scalar("select sql from sqlite_master where type = 'table' and name = ?", [$table]);
        $sqlBefore = ['job_listings' => $tableSql('job_listings'), 'companies' => $tableSql('companies'), 'users' => $tableSql('users')];
        $this->assertSame(3, $before['job_listings']);
        $this->assertSame(1, $before['applications']);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $after = $this->rowCounts();
        $this->assertSame($before, array_intersect_key($after, $before));
        foreach (['audit_logs', 'platform_settings', 'reports', 'security_events', 'user_settings', 'candidate_profiles', 'company_members', 'recruitment_offers'] as $table) {
            $this->assertSame(0, $after[$table]);
        }
        $this->assertSame([], DB::select('pragma foreign_key_check'));
        $this->assertSame(1, (int) DB::scalar('pragma foreign_keys'));

        // The tables were altered in place, not rebuilt: their old definition is still there, only extended.
        foreach ($sqlBefore as $table => $sql) {
            $head = substr($sql, 0, (int) strpos($sql, '"updated_at" datetime') + strlen('"updated_at" datetime'));
            $this->assertStringStartsWith($head, $tableSql($table), $table);
        }
        $this->assertStringContainsString(substr($sqlBefore['job_listings'], (int) strpos($sqlBefore['job_listings'], ', foreign key')), $tableSql('job_listings'));
        $this->assertSame(1, DB::table('sqlite_master')->where('type', 'trigger')->where('name', 'probe_trigger')->count(), 'a trigger on job_listings must survive');
        $this->assertSame(3, JobListing::where('moderation_status', 'approved')->count());
        $this->assertTrue(Schema::hasColumns('companies', ['verified_at', 'verified_by']));
    }

    public function test_reverting_the_migrations_keeps_every_row(): void
    {
        $this->populate();
        $before = $this->rowCounts();

        $this->rollbackOwnMigrations();

        $after = $this->rowCounts();
        $this->assertSame($after, array_intersect_key($before, $after));
        foreach (['audit_logs', 'platform_settings', 'reports', 'security_events', 'user_settings', 'candidate_profiles', 'company_members', 'recruitment_offers'] as $table) {
            $this->assertArrayNotHasKey($table, $after);
        }
        $this->assertSame([], DB::select('pragma foreign_key_check'));
        $this->assertSame(1, (int) DB::scalar('pragma foreign_keys'));
        $this->assertFalse(Schema::hasColumn('job_listings', 'moderation_status'));
        $this->assertFalse(Schema::hasColumn('companies', 'verified_by'));
        $this->assertFalse(Schema::hasColumn('users', 'admin_level'));

        // ...and they can be applied again.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasColumns('job_listings', ['moderation_status', 'moderation_note', 'moderated_by', 'moderated_at']));
        $this->assertSame([], DB::select('pragma foreign_key_check'));
    }
}
