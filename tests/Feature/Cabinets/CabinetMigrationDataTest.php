<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Notifications\NotificationCategory;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use App\Models\Notifications\CabinetNotification;
use App\Models\Skills\Skill;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteSchemaEntry;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseMigrations;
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
        $migrationTable = config('database.migrations.table');
        foreach (array_column(Schema::getTables('main'), 'name') as $table) {
            if ($table !== $migrationTable) {
                $counts[$table] = (new class extends Model {})->setTable($table)->newQuery()->count();
            }
        }
        ksort($counts);

        return $counts;
    }

    private function populate(): void
    {
        $employer = $this->employer();
        $seeker = $this->seeker();
        $skill = Skill::factory()->create();
        $jobs = JobListing::factory()->count(3)->for($employer->company)->for(Category::factory()->create())
            ->make(['created_at' => now(), 'updated_at' => now()]);
        JobListing::withoutTimestamps(function () use ($jobs): void {
            foreach ($jobs as $job) {
                $attributes = $job->getAttributes();
                if (! Schema::hasColumn($job->getTable(), 'title_sort_key')) {
                    unset($attributes['title_sort_key']);
                }
                $job->setRawAttributes($attributes);
                $job->save();
            }
        });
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
        $id = CabinetNotification::query()->insertGetId($notice);

        $migration->up();

        $this->assertDatabaseHas(CabinetNotification::class, $notice + [
            'id' => $id,
            'category' => NotificationCategory::System->value,
            'company_id' => null,
            'related_id' => null,
        ]);
        $this->assertTrue(Schema::hasIndex((new CabinetNotification)->getTable(), ['user_id', 'category', 'id']));
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
    }

    public function test_applying_the_migrations_keeps_every_row_and_constraint(): void
    {
        $this->assertContains('2026_12_20_000800_create_reports_table', $this->ownMigrations());
        $this->rollbackOwnMigrations();
        $this->assertFalse(Schema::hasTable((new Report)->getTable()));
        $this->assertFalse(Schema::hasColumn((new User)->getTable(), 'is_admin'));
        $this->assertFalse(Schema::hasColumn((new JobListing)->getTable(), 'moderated_by'));

        $this->populate();
        $before = $this->rowCounts();
        $tableSql = fn (string $table) => SqliteSchemaEntry::query()->where('type', 'table')->where('name', $table)->value('sql');
        $jobTable = (new JobListing)->getTable();
        $modelTables = array_map(fn (string $model) => (new $model)->getTable(), [JobListing::class, Company::class, User::class]);
        $sqlBefore = array_combine($modelTables, array_map($tableSql, $modelTables));
        $this->assertSame(3, $before[$jobTable]);
        $this->assertSame(1, $before[(new Application)->getTable()]);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $after = $this->rowCounts();
        $this->assertSame($before, array_intersect_key($after, $before));
        foreach (['audit_logs', 'platform_settings', 'reports', 'security_events', 'user_settings', 'candidate_profiles', 'company_members', 'recruitment_offers'] as $table) {
            $this->assertSame(0, $after[$table]);
        }
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
        $this->assertForeignKeysEnabled();

        // The tables were altered in place, not rebuilt: their old definition is still there, only extended.
        foreach ($sqlBefore as $table => $sql) {
            $head = substr($sql, 0, (int) strpos($sql, '"updated_at" datetime') + strlen('"updated_at" datetime'));
            $this->assertStringStartsWith($head, $tableSql($table), $table);
        }
        $this->assertStringContainsString(substr($sqlBefore[$jobTable], (int) strpos($sqlBefore[$jobTable], ', foreign key')), $tableSql($jobTable));
        $this->assertSame(3, JobListing::query()->whereColumn('publication_order_at', 'created_at')->count());
        $this->assertSame(3, JobListing::where('moderation_status', 'approved')->count());
        $this->assertTrue(Schema::hasColumns((new Company)->getTable(), ['verified_at', 'verified_by']));
    }

    public function test_pending_job_migrations_preserve_installed_job_triggers(): void
    {
        $triggers = SqliteSchemaEntry::query()->where('type', 'trigger')->where('tbl_name', (new JobListing)->getTable());
        $installed = $triggers->orderBy('name')->pluck('sql', 'name')->all();
        $this->assertNotEmpty($installed);
        $path = ['database/migrations/2026_12_26_000050_index_job_title_order.php'];

        $this->artisan('migrate:rollback', ['--path' => $path, '--force' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn((new JobListing)->getTable(), 'title_sort_key'));
        $this->artisan('migrate', ['--path' => $path, '--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasColumn((new JobListing)->getTable(), 'title_sort_key'));
        $this->assertSame($installed, $triggers->pluck('sql', 'name')->all());
        $this->assertForeignKeysEnabled();
    }

    private function assertForeignKeysEnabled(): void
    {
        $state = new class extends Model
        {
            protected $table = 'pragma_foreign_keys';
        };
        $this->assertSame(1, (int) $state->newQuery()->value('foreign_keys'));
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
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
        $this->assertForeignKeysEnabled();
        $this->assertFalse(Schema::hasColumn((new JobListing)->getTable(), 'moderation_status'));
        $this->assertFalse(Schema::hasColumn((new Company)->getTable(), 'verified_by'));
        $this->assertFalse(Schema::hasColumn((new User)->getTable(), 'admin_level'));

        // ...and they can be applied again.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasColumns((new JobListing)->getTable(), ['moderation_status', 'moderation_note', 'moderated_by', 'moderated_at']));
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
    }
}
