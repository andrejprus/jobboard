<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_detail_sections', function (Blueprint $table): void {
            $table->string('page', 32)->primary();
            $table->unsignedBigInteger('revision')->default(0);
            $table->json('sections');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_detail_sections');
    }
};
