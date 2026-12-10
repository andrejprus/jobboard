<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('CREATE INDEX job_skill_skill_listing ON job_skill(skill_id, job_listing_id)');
        DB::statement('CREATE INDEX skill_user_skill_candidate ON skill_user(skill_id, user_id)');
        if (version_compare((string) DB::scalar('SELECT sqlite_version()'), '3.34.0', '<')
            || ! DB::scalar("SELECT EXISTS (SELECT 1 FROM pragma_module_list WHERE name = 'fts5')")
            || ! DB::scalar('PRAGMA trusted_schema')) {
            return;
        }

        DB::statement("CREATE VIRTUAL TABLE job_listing_search USING fts5(title, description, tokenize='trigram', content='')");
        $public = static fn (string $row): string => "{$row}.status = 'active' AND {$row}.moderation_status = 'approved'
            AND {$row}.is_draft = 0 AND {$row}.archived_at IS NULL AND {$row}.paused_at IS NULL";
        DB::statement('INSERT INTO job_listing_search(rowid, title, description)
            SELECT id, title, description FROM job_listings WHERE '.$public('job_listings'));

        DB::unprepared("CREATE TRIGGER job_listing_search_insert AFTER INSERT ON job_listings BEGIN
            INSERT INTO job_listing_search(rowid, title, description)
                SELECT new.id, new.title, new.description WHERE {$public('new')};
            END");
        DB::unprepared("CREATE TRIGGER job_listing_search_update
            AFTER UPDATE OF title, description, status, moderation_status, is_draft, archived_at, paused_at ON job_listings BEGIN
            INSERT INTO job_listing_search(job_listing_search, rowid, title, description)
                SELECT 'delete', old.id, old.title, old.description WHERE {$public('old')};
            INSERT INTO job_listing_search(rowid, title, description)
                SELECT new.id, new.title, new.description WHERE {$public('new')};
            END");
        DB::unprepared("CREATE TRIGGER job_listing_search_delete AFTER DELETE ON job_listings BEGIN
            INSERT INTO job_listing_search(job_listing_search, rowid, title, description)
                SELECT 'delete', old.id, old.title, old.description WHERE {$public('old')};
            END");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('DROP TRIGGER IF EXISTS job_listing_search_delete');
        DB::statement('DROP TRIGGER IF EXISTS job_listing_search_update');
        DB::statement('DROP TRIGGER IF EXISTS job_listing_search_insert');
        DB::statement('DROP TABLE IF EXISTS job_listing_search');
        DB::statement('DROP INDEX IF EXISTS skill_user_skill_candidate');
        DB::statement('DROP INDEX IF EXISTS job_skill_skill_listing');
    }
};
