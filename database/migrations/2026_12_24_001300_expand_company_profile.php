<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->string('short_description', 500)->nullable();
            $table->foreignId('industry_id')->nullable()->constrained('reference_entries')->nullOnDelete();
            $table->string('public_address')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('public_email')->nullable();
            $table->string('public_phone', 100)->nullable();
            $table->string('linkedin_url')->nullable();
            $table->string('facebook_url')->nullable();
            $table->json('company_languages')->nullable();
            $table->json('media')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->dropForeign(['industry_id']);
            $table->dropColumn([
                'short_description', 'industry_id', 'public_address', 'postal_code', 'public_email', 'public_phone',
                'linkedin_url', 'facebook_url', 'company_languages', 'media',
            ]);
        });
    }
};
