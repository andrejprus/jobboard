<?php

use App\Models\Settings\PrivateImportRecord;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $database = DB::connection();
        if (! $database instanceof MySqlConnection) {
            return;
        }

        $name = (new PrivateImportRecord)->getTable();
        $engine = static fn () => collect($database->getSchemaBuilder()->getTables($database->getDatabaseName()))
            ->firstWhere('name', $database->getTablePrefix().$name)['engine'] ?? null;
        if ($engine() === 'InnoDB') {
            return;
        }

        // Only this new, unused queue on hosts defaulting to MyISAM is eligible.
        if ($engine() !== null && ($engine() !== 'MyISAM' || PrivateImportRecord::query()->exists())) {
            throw new RuntimeException('An existing import queue requires manual review.');
        }
        $definition = require __DIR__.'/2026_12_29_000001_create_private_import_queue.php';
        $definition->down();
        $definition->up();
        if ($engine() !== 'InnoDB') {
            throw new RuntimeException('The import queue requires InnoDB.');
        }
    }

    public function down(): void
    {
        // Retain transactional storage and every pending row on rollback.
    }
};
