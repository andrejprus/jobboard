<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DOCUMENT_COLUMNS = [
        'applications' => 'cover_letter_document',
        'recruitment_notes' => 'body_document',
        'recruitment_interviews' => 'instructions_document',
        'recruitment_tasks' => 'description_document',
        'recruitment_talent_entries' => 'note_document',
        'reference_entries' => 'description_document',
        'cabinet_notifications' => 'message_document',
    ];

    public function up(): void
    {
        foreach (self::DOCUMENT_COLUMNS as $tableName => $column) {
            Schema::table($tableName, function (Blueprint $table) use ($column): void {
                $table->json($column)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::DOCUMENT_COLUMNS as $tableName => $column) {
            Schema::table($tableName, function (Blueprint $table) use ($column): void {
                $table->dropColumn($column);
            });
        }
    }
};
