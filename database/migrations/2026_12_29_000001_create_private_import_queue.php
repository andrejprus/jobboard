<?php

use App\Models\Settings\PrivateImportRecord;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('private_import_queue', static function (Blueprint $table): void {
            $table->id();
            $table->string('source', 96);
            $table->string('entity', 64);
            $table->char('fingerprint', 64);
            $table->longText('encrypted_record');
            $table->timestamp('created_at');
            $table->unique(['source', 'entity', 'fingerprint'], 'private_import_identity');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('private_import_queue')) {
            if (PrivateImportRecord::query()->exists()) {
                throw new RuntimeException('Pending private imports');
            }
            Schema::drop('private_import_queue');
        }
    }
};
