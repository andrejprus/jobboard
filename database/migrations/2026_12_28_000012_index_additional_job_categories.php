<?php

use App\Actions\Jobs\IndexAdditionalCategories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_additional_categories', static function (Blueprint $table): void {
            $table->foreignId('job_id')->constrained('job_form_details', 'job_id')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->primary(['job_id', 'category_id']);
            $table->index(['category_id','job_id']);
        });
        app(IndexAdditionalCategories::class)->rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('job_additional_categories');
    }
};
