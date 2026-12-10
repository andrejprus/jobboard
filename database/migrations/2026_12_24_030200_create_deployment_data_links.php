<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployment_data_links', function (Blueprint $table): void {
            $table->string('source', 80);
            $table->string('table_name', 80);
            $table->string('source_key');
            $table->text('target_key');
            $table->text('field_hashes');
            $table->primary(['source', 'table_name', 'source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployment_data_links');
    }
};
