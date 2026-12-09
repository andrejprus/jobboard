<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moderation state of a job (`approved` | `hidden`) and who set it.
 *
 * `moderated_by` is added with a raw `ALTER TABLE ... ADD COLUMN ... REFERENCES`, which SQLite runs in place.
 * Laravel's `foreignId()->constrained()` would rebuild the whole table instead (create temp table, copy,
 * drop, rename): with foreign keys on, that drop cascades into applications and job_skill, and any trigger
 * on the table is lost. down() has to rebuild (SQLite cannot drop a column that carries a foreign key),
 * so the migration runs outside a transaction, where `PRAGMA foreign_keys = OFF` takes effect.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->string('moderation_status', 20)->default('approved');
            $table->string('moderation_note', 1000)->nullable();
            $table->timestamp('moderated_at')->nullable();
            $table->index('moderation_status');
        });

        DB::statement('alter table "job_listings" add column "moderated_by" integer null references "users" ("id") on delete set null');
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropIndex(['moderation_status']);
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropForeign(['moderated_by']);
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn(['moderation_status', 'moderation_note', 'moderated_by', 'moderated_at']);
        });
    }
};
