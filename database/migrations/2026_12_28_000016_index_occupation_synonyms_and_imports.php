<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('occupation_imports', static function (Blueprint $table): void {
            $table->id();
            $table->string('source', 32);
            $table->string('version', 32);
            $table->string('locale', 42);
            $table->char('checksum', 64);
            $table->json('statistics');
            $table->timestamp('imported_at')->index();
            $table->unique(['source', 'version', 'locale', 'checksum'], 'occupation_import_identity');
        });

        Schema::create('occupation_synonyms', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reference_id')->constrained('reference_entries')->cascadeOnDelete();
            $table->string('locale', 42);
            $table->string('name', 500);
            $table->string('normalized', 750);
            $table->string('kind', 32);
            $table->string('source', 32);
            $table->boolean('active')->default(true);
            $table->unique(['reference_id', 'locale', 'name'], 'occupation_alias_identity');
            $table->index(['normalized', 'active', 'reference_id'], 'occupation_alias_search');
            $table->index(['reference_id', 'active', 'locale'], 'occupation_alias_owner');
            $table->index(['locale', 'active'], 'occupation_alias_language');
        });

        Schema::table('job_form_details', static function (Blueprint $table): void {
            $table->unsignedBigInteger('specialization_id')->nullable()->virtualAsJson('data->specialization_id');
            $table->index(['specialization_id', 'job_id']);
        });
        Schema::table('occupation_reference_links', static function (Blueprint $table): void {
            $table->index(['kind', 'enabled', 'occupation_id', 'reference_id'], 'occupation_link_totals');
        });
    }

    public function down(): void
    {
        Schema::table('occupation_reference_links', static function (Blueprint $table): void {
            $table->dropIndex('occupation_link_totals');
        });
        Schema::table('job_form_details', static function (Blueprint $table): void {
            $table->dropIndex(['specialization_id', 'job_id']);
            $table->dropColumn('specialization_id');
        });
        Schema::dropIfExists('occupation_synonyms');
        Schema::dropIfExists('occupation_imports');
    }
};
