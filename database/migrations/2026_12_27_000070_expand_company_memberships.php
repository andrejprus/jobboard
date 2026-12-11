<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_members', function (Blueprint $table): void {
            // Adding columns in place keeps the existing SQLite department triggers intact.
            $table->unsignedBigInteger('location_id')->nullable()->index();
            $table->string('membership_status', 20)->nullable()->index();
            $table->string('work_email', 255)->nullable();
            $table->string('work_phone', 100)->nullable();
            $table->text('professional_description')->nullable();
            $table->boolean('is_public_contact')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('company_members', function (Blueprint $table): void {
            $table->dropIndex(['location_id']);
            $table->dropIndex(['membership_status']);
            $table->dropColumn(['location_id', 'membership_status', 'work_email', 'work_phone', 'professional_description', 'is_public_contact']);
        });
    }
};
