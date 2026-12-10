<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'companies', 'categories', 'job_types', 'job_listings', 'applications', 'personal_access_tokens',
        'resume_alerts', 'skills', 'skill_synonyms', 'skill_user', 'job_skill', 'conversations', 'messages',
    ];

    public function test_all_migrations_roll_back_and_run_again(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} should exist after migrating");
        }

        $this->artisan('migrate:reset')->assertSuccessful();
        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} should be dropped by its migration's down()");
        }

        $this->artisan('migrate')->assertSuccessful();
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} should exist after migrating again");
        }
        $this->assertTrue(Schema::hasColumns('users', ['role']));
        $this->assertTrue(Schema::hasColumns('job_listings', ['company_id', 'category_id', 'job_type_id', 'slug', 'status']));
        $this->assertTrue(Schema::hasColumns('messages', ['conversation_id', 'sender_id', 'content', 'read_at']));
    }
}
