<?php

use App\Models\Companies\CompanyProfile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(new CompanyProfile()->getTable(), function (Blueprint $table): void {
            $table->json('media_metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(new CompanyProfile()->getTable(), function (Blueprint $table): void {
            $table->dropColumn('media_metadata');
        });
    }
};
