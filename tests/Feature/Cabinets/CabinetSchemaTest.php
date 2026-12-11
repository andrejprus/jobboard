<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Moderation\ModerationStatus;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use App\Models\Settings\PlatformSetting;
use App\Models\SystemHealth\SqliteSchemaEntry;
use App\Models\Users\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The cabinet tables apply on a fresh (in-memory) database; see CabinetMigrationDataTest for populated databases.
 */
class CabinetSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_new_tables_and_columns_exist(): void
    {
        $columns = [
            'users' => ['is_admin', 'admin_level', 'blocked_at', 'blocked_reason', 'last_login_at'],
            'job_listings' => ['moderation_status', 'moderation_note', 'moderated_by', 'moderated_at'],
            'companies' => ['verified_at', 'verified_by'],
            'user_settings' => ['id', 'user_id', 'data', 'created_at', 'updated_at'],
            'platform_settings' => ['id', 'key', 'value', 'updated_by', 'created_at', 'updated_at'],
            'audit_logs' => ['id', 'actor_id', 'action', 'subject_type', 'subject_id', 'meta', 'ip', 'user_agent', 'created_at'],
            'security_events' => ['id', 'user_id', 'email', 'type', 'ip', 'user_agent', 'meta', 'created_at'],
            'reports' => ['id', 'reporter_id', 'reportable_type', 'reportable_id', 'reason', 'details', 'status', 'resolved_by', 'resolved_at', 'resolution_note', 'created_at', 'updated_at'],
        ];

        foreach ($columns as $table => $expected) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertTrue(Schema::hasColumns($table, $expected), $table);
        }

        $this->assertFalse(Schema::hasColumn('audit_logs', 'updated_at'));
        $this->assertFalse(Schema::hasColumn('security_events', 'updated_at'));
    }

    public function test_indexes(): void
    {
        $indexes = [
            'users' => [['is_admin']],
            'job_listings' => [['moderation_status']],
            'audit_logs' => [['action'], ['subject_type', 'subject_id']],
            'security_events' => [['ip'], ['type', 'created_at']],
            'reports' => [['status'], ['reportable_type', 'reportable_id']],
            'platform_settings' => [['key']],
            'user_settings' => [['user_id']],
        ];

        foreach ($indexes as $table => $sets) {
            foreach ($sets as $columns) {
                $this->assertTrue(Schema::hasIndex($table, $columns), $table.'('.implode(',', $columns).')');
            }
        }

        $this->assertTrue(Schema::hasIndex('platform_settings', ['key'], 'unique'));
        $this->assertTrue(Schema::hasIndex('user_settings', ['user_id'], 'unique'));
    }

    public function test_foreign_keys_and_their_delete_actions(): void
    {
        $actions = [
            'job_listings' => ['moderated_by' => 'set null'],
            'companies' => ['user_id' => 'cascade', 'verified_by' => 'set null'],
            'user_settings' => ['user_id' => 'cascade'],
            'platform_settings' => ['updated_by' => 'set null'],
            'audit_logs' => ['actor_id' => 'set null'],
            'security_events' => ['user_id' => 'set null'],
            'reports' => ['reporter_id' => 'cascade', 'resolved_by' => 'set null'],
        ];

        foreach ($actions as $table => $expected) {
            $found = collect(Schema::getForeignKeys($table))
                ->filter(fn (array $fk) => $fk['foreign_table'] === 'users')
                ->mapWithKeys(fn (array $fk) => [$fk['columns'][0] => $fk['on_delete']])
                ->all();

            $this->assertEquals($expected, $found, $table);
        }
    }

    public function test_existing_constraints_survive_the_in_place_column_additions(): void
    {
        $sql = fn (string $table) => SqliteSchemaEntry::query()->where('type', 'table')->where('name', $table)->value('sql');

        $this->assertStringContainsString("check (\"status\" in ('active', 'closed'))", $sql((new JobListing)->getTable()));
        $this->assertStringContainsString('foreign key("company_id") references "companies"("id") on delete cascade', $sql((new JobListing)->getTable()));
        $this->assertStringContainsString("check (\"role\" in ('seeker', 'employer'))", $sql((new User)->getTable()));
        $this->assertTrue(Schema::hasIndex('job_listings', ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex('companies', ['slug'], 'unique'));
    }

    public function test_deleting_a_reporter_deletes_the_report_but_deleting_the_resolver_keeps_it(): void
    {
        $report = Report::factory()->resolved()->create();
        $resolver = $report->resolver;
        $reporter = $report->reporter;

        $resolver->delete();
        $this->assertNull($report->fresh()->resolved_by);

        $reporter->delete();
        $this->assertModelMissing($report);
    }

    public function test_columns_default_sensibly(): void
    {
        $user = User::factory()->create()->fresh();
        $this->assertFalse($user->isAdmin());
        $this->assertNull($user->admin_level);
        $this->assertNull($user->blocked_at);

        $job = JobListing::factory()->create()->fresh();
        $this->assertSame(ModerationStatus::Approved, $job->moderation_status);
        $this->assertNull($job->moderated_by);

        $this->assertNull(Company::factory()->create()->fresh()->verified_at);

        $this->expectException(QueryException::class);
        PlatformSetting::query()->insert([['key' => 'k', 'created_at' => now(), 'updated_at' => now()], ['key' => 'k', 'created_at' => now(), 'updated_at' => now()]]);
    }
}
