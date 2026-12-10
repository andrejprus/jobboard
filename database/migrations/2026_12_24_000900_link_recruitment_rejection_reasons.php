<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['recruitment_cases', 'recruitment_stage_transitions'];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::TABLES as $table) {
                if (DB::getDriverName() !== 'sqlite') {
                    Schema::table($table, function (Blueprint $schema): void {
                        $schema->foreignId('closing_reason_reference_id')->nullable()->constrained('reference_entries')->restrictOnDelete();
                    });

                    continue;
                }

                // Add the nullable foreign key without rebuilding the table or dropping its tenant guards.
                DB::statement("ALTER TABLE {$table} ADD COLUMN closing_reason_reference_id INTEGER REFERENCES reference_entries(id) ON DELETE RESTRICT");
                foreach (['insert' => 'INSERT', 'update' => 'UPDATE OF closing_reason_reference_id'] as $name => $event) {
                    DB::unprepared("CREATE TRIGGER {$table}_reason_{$name} BEFORE {$event} ON {$table}
                        WHEN NEW.closing_reason_reference_id IS NOT NULL AND NOT EXISTS (
                            SELECT 1 FROM reference_entries WHERE id = NEW.closing_reason_reference_id AND kind = 'rejection_reasons'
                        )
                        BEGIN SELECT RAISE(ABORT, 'Invalid recruitment rejection reason'); END");
                }
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (self::TABLES as $table) {
                if (DB::getDriverName() !== 'sqlite') {
                    Schema::table($table, fn (Blueprint $schema) => $schema->dropConstrainedForeignId('closing_reason_reference_id'));

                    continue;
                }

                DB::statement("DROP TRIGGER IF EXISTS {$table}_reason_insert");
                DB::statement("DROP TRIGGER IF EXISTS {$table}_reason_update");
                DB::statement("ALTER TABLE {$table} DROP COLUMN closing_reason_reference_id");
            }
        });
    }
};
