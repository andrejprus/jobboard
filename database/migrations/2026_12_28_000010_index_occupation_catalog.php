<?php

use App\Models\JobCategories\OccupationBranch;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reference_entries', function (Blueprint $table): void {
            $table->unique(['id','kind'], 'occupation_reference_type');
            $table->unique(['id','kind','parent_id'], 'occupation_reference_path');
        });
        Schema::table('reference_source_records', function (Blueprint $table): void {
            $table->index(['source','classification_code','reference_id'], 'occupation_source_lookup');
        });

        // The composite keys bind the same parent to both the child and a category.
        // An update of parent_id cascades here and must still satisfy the category FK.
        Schema::create('occupation_branches', function (Blueprint $table): void {
            $table->unsignedBigInteger('subcategory_id')->primary();
            $table->enum('subcategory_kind',['subcategories'])->default('subcategories');
            $table->unsignedBigInteger('category_id');
            $table->enum('category_kind',['categories'])->default('categories');
            $table->foreign(['subcategory_id','subcategory_kind','category_id'], 'branch_path')
                ->references(['id','kind','parent_id'])->on('reference_entries')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign(['category_id','category_kind'], 'branch_root')
                ->references(['id','kind'])->on('reference_entries')->restrictOnUpdate()->restrictOnDelete();
            $table->index(['category_id','subcategory_id']);
        });
        ReferenceEntry::query()->where('kind','subcategories')->whereRelation('parent','kind','categories')
            ->select(['id','parent_id'])->chunkById(200, static function (Collection $rows): void {
                OccupationBranch::query()->insert($rows->map(static fn (ReferenceEntry $row): array => [
                    'subcategory_id'=>$row->id,'category_id'=>$row->parent_id,
                ])->all());
            });

        Schema::create('occupation_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reference_id')->constrained('reference_entries')->cascadeOnDelete();
            $table->string('locale',42);
            $table->text('sort_key');
            $table->string('normalized',512);
            $table->unique(['reference_id','locale']);
            $table->index(['locale','sort_key','reference_id'], 'occupation_local_order');
            $table->index(['normalized','reference_id'], 'occupation_name_lookup');
        });
        Schema::table('job_form_details', function (Blueprint $table): void {
            $table->unsignedBigInteger('subcategory_id')->nullable()->virtualAsJson('data->subcategory_id');
            $table->index(['subcategory_id','job_id']);
        });
    }

    public function down(): void
    {
        Schema::table('job_form_details',function (Blueprint $table): void {
            $table->dropIndex(['subcategory_id','job_id']);
            $table->dropColumn('subcategory_id');
        });
        Schema::dropIfExists('occupation_terms');
        Schema::dropIfExists('occupation_branches');
        Schema::table('reference_source_records',fn (Blueprint $table) => $table->dropIndex('occupation_source_lookup'));
        Schema::table('reference_entries',function (Blueprint $table): void {
            $table->dropUnique('occupation_reference_path');
            $table->dropUnique('occupation_reference_type');
        });
    }
};
