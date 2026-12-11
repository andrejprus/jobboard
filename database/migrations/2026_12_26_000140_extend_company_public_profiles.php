<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->double('office_latitude')->nullable();
            $table->double('office_longitude')->nullable();
            $table->string('office_hours')->nullable();
            $table->text('arrival_instructions')->nullable();
            $table->text('accessibility_info')->nullable();
            $table->text('products_services')->nullable();
            $table->string('careers_url')->nullable();
            $table->timestamp('demo_profile_seeded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->dropColumn([
                'office_latitude', 'office_longitude', 'office_hours', 'arrival_instructions',
                'accessibility_info', 'products_services', 'careers_url', 'demo_profile_seeded_at',
            ]);
        });
    }
};
