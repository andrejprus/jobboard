<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recruitment_offers', function (Blueprint $table): void {
            $table->json('terms_document')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recruitment_offers', function (Blueprint $table): void {
            $table->dropColumn('terms_document');
        });
    }
};
