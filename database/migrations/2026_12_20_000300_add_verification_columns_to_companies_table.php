<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company verification (who verified it and when). `verified_by` is added in place with a raw
 * `ALTER TABLE ... ADD COLUMN ... REFERENCES`; see the job_listings migration for why the table is not rebuilt.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable();
        });

        DB::statement('alter table "companies" add column "verified_by" integer null references "users" ("id") on delete set null');
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['verified_at', 'verified_by']);
        });
    }
};
