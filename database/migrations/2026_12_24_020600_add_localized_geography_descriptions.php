<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['countries', 'regions', 'cities'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->json('description_labels')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['cities', 'regions', 'countries'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('description_labels');
            });
        }
    }
};
