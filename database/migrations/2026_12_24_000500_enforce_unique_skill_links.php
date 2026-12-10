<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LINKS = [
        'skill_user' => ['user_id', 'skill_user_candidate_skill'],
        'job_skill' => ['job_listing_id', 'job_skill_listing_skill'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::LINKS as $table => [$owner]) {
                if (DB::table($table)->select($owner, 'skill_id')->groupBy($owner, 'skill_id')->havingRaw('COUNT(*) > 1')->exists()) {
                    throw new RuntimeException("Duplicate skill links in {$table}; reconcile existing records before migrating.");
                }
            }

            foreach (self::LINKS as $table => [$owner, $index]) {
                Schema::table($table, function (Blueprint $blueprint) use ($owner, $index): void {
                    $blueprint->dropIndex($index);
                    $blueprint->unique([$owner, 'skill_id'], $index);
                });
            }
        });
    }

    public function down(): void
    {
        foreach (self::LINKS as $table => [$owner, $index]) {
            Schema::table($table, function (Blueprint $blueprint) use ($owner, $index): void {
                $blueprint->dropUnique($index);
                $blueprint->index([$owner, 'skill_id'], $index);
            });
        }
    }
};
