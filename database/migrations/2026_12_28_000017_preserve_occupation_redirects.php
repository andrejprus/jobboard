<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('occupation_merges', static function (Blueprint $table): void {
            $table->foreignId('duplicate_id')->primary()->constrained('reference_entries')->restrictOnDelete();
            $table->foreignId('canonical_id')->index()->constrained('reference_entries')->restrictOnDelete();
            $table->char('revision', 64);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occupation_merges');
    }
};
