<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_content', function (Blueprint $table): void {
            $table->json('body_document')->nullable();
        });

        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->json('description_document')->nullable();
            $table->json('history_document')->nullable();
            $table->json('mission_document')->nullable();
            $table->json('culture_document')->nullable();
            $table->json('work_conditions_document')->nullable();
            $table->json('benefits_document')->nullable();
            $table->json('development_document')->nullable();
            $table->json('hiring_process_document')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->dropColumn([
                'description_document', 'history_document', 'mission_document', 'culture_document',
                'work_conditions_document', 'benefits_document', 'development_document', 'hiring_process_document',
            ]);
        });

        Schema::table('platform_content', function (Blueprint $table): void {
            $table->dropColumn('body_document');
        });
    }
};
