<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_write_requests', function (Blueprint $table): void {
            $table->foreignId('application_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('key_hash', 64);
            $table->char('payload_hash', 64);
            $table->text('screening_schema');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_write_requests');
    }
};
