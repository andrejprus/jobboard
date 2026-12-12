<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Moderation\ModerationStatus;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use App\Models\Security\SecurityEvent;
use App\Models\Settings\PlatformSetting;
use App\Models\Settings\UserSetting;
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
            (new User)->getTable() => ['is_admin', 'admin_level', 'blocked_at', 'blocked_reason', 'last_login_at'],
            (new JobListing)->getTable() => ['moderation_status', 'moderation_note', 'moderated_by', 'moderated_at'],
            (new Company)->getTable() => ['verified_at', 'verified_by'],
            (new UserSetting)->getTable() => ['id', 'user_id', 'data', 'created_at', 'updated_at'],
            (new PlatformSetting)->getTable() => ['id', 'key', 'value', 'updated_by', 'created_at', 'updated_at'],
            (new AuditLog)->getTable() => ['id', 'actor_id', 'action', 'subject_type', 'subject_id', 'meta', 'ip', 'user_agent', 'created_at'],
            (new SecurityEvent)->getTable() => ['id', 'user_id', 'email', 'type', 'ip', 'user_agent', 'meta', 'created_at'],
            (new Report)->getTable() => ['id', 'reporter_id', 'reportable_type', 'reportable_id', 'reason', 'details', 'status', 'resolved_by', 'resolved_at', 'resolution_note', 'created_at', 'updated_at'],
        ];

        foreach ($columns as $table => $expected) {
            $this->assertTrue(Schema::hasTable($table), $table);
            $this->assertTrue(Schema::hasColumns($table, $expected), $table);
        }

        $this->assertFalse(Schema::hasColumn((new AuditLog)->getTable(), 'updated_at'));
        $this->assertFalse(Schema::hasColumn((new SecurityEvent)->getTable(), 'updated_at'));
    }

    public function test_indexes(): void
    {
        $indexes = [
            (new User)->getTable() => [['is_admin']],
            (new JobListing)->getTable() => [['moderation_status']],
            (new AuditLog)->getTable() => [['action'], ['subject_type', 'subject_id']],
            (new SecurityEvent)->getTable() => [['ip'], ['type', 'created_at']],
            (new Report)->getTable() => [['status'], ['reportable_type', 'reportable_id']],
            (new PlatformSetting)->getTable() => [['key']],
            (new UserSetting)->getTable() => [['user_id']],
        ];

        foreach ($indexes as $table => $sets) {
            foreach ($sets as $columns) {
                $this->assertTrue(Schema::hasIndex($table, $columns), $table.'('.implode(',', $columns).')');
            }
        }

        $this->assertTrue(Schema::hasIndex((new PlatformSetting)->getTable(), ['key'], 'unique'));
        $this->assertTrue(Schema::hasIndex((new UserSetting)->getTable(), ['user_id'], 'unique'));
    }

    public function test_foreign_keys_and_their_delete_actions(): void
    {
        $actions = [
            (new JobListing)->getTable() => ['moderated_by' => 'set null'],
            (new Company)->getTable() => ['user_id' => 'cascade', 'verified_by' => 'set null'],
            (new UserSetting)->getTable() => ['user_id' => 'cascade'],
            (new PlatformSetting)->getTable() => ['updated_by' => 'set null'],
            (new AuditLog)->getTable() => ['actor_id' => 'set null'],
            (new SecurityEvent)->getTable() => ['user_id' => 'set null'],
            (new Report)->getTable() => ['reporter_id' => 'cascade', 'resolved_by' => 'set null'],
        ];

        foreach ($actions as $table => $expected) {
            $found = collect(Schema::getForeignKeys($table))
                ->filter(fn (array $fk) => $fk['foreign_table'] === (new User)->getTable())
                ->mapWithKeys(fn (array $fk) => [$fk['columns'][0] => $fk['on_delete']])
                ->all();

            $this->assertEquals($expected, $found, $table);
        }
    }

    public function test_existing_constraints_survive_the_in_place_column_additions(): void
    {
        $sql = fn (string $table) => SqliteSchemaEntry::query()->where('type', 'table')->where('name', $table)->value('sql');

        $this->assertStringContainsString("check (\"status\" in ('active', 'closed'))", $sql((new JobListing)->getTable()));
        $companyKey = collect(Schema::getForeignKeys((new JobListing)->getTable()))->sole(
            static fn (array $key): bool => $key['columns'] === ['company_id']
        );
        $this->assertSame((new Company)->getTable(), $companyKey['foreign_table']);
        $this->assertSame([(new Company)->getKeyName()], $companyKey['foreign_columns']);
        $this->assertSame('cascade', $companyKey['on_delete']);
        $this->assertStringContainsString("check (\"role\" in ('seeker', 'employer'))", $sql((new User)->getTable()));
        $this->assertTrue(Schema::hasIndex((new JobListing)->getTable(), ['slug'], 'unique'));
        $this->assertTrue(Schema::hasIndex((new Company)->getTable(), ['slug'], 'unique'));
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
