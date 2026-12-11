<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_source_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reference_id')->constrained('reference_entries')->cascadeOnDelete();
            $table->string('source', 24);
            $table->string('version', 24);
            $table->string('uri')->unique();
            $table->string('classification_code', 40)->nullable();
            $table->json('metadata');
            $table->index('reference_id');
        });

        Schema::create('occupation_reference_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('occupation_id')->constrained('reference_entries')->cascadeOnDelete();
            $table->foreignId('reference_id')->constrained('reference_entries')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->unique(['occupation_id', 'kind', 'reference_id'], 'occupation_links_identity');
            $table->index(['reference_id', 'kind', 'occupation_id'], 'occupation_links_reverse');
        });
        Schema::table('job_form_details', function (Blueprint $table): void {
            $table->unsignedBigInteger('profession_id')->virtualAs("json_extract(data, '$.profession_id')");
            $table->index('profession_id');
        });
        Schema::table('reference_entries', function (Blueprint $table): void {
            $table->index(['kind', 'parent_id', 'active'], 'reference_active_branch');
        });
    }

    public function down(): void
    {
        Schema::table('reference_entries', function (Blueprint $table): void {
            $table->dropIndex('reference_active_branch');
        });
        Schema::table('job_form_details', function (Blueprint $table): void {
            $table->dropIndex(['profession_id']);
            $table->dropColumn('profession_id');
        });
        Schema::dropIfExists('occupation_reference_links');
        Schema::dropIfExists('reference_source_records');
    }
};
