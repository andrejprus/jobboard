<?php

use App\Models\Companies\CompanyOffice;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(new JobListing()->getTable(), function (Blueprint $table): void {
            $table->foreignIdFor(CompanyOffice::class)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table(new JobListing()->getTable(), function (Blueprint $table): void {
            $table->dropIndex(['company_office_id']);
            $table->dropColumn('company_office_id');
        });
    }
};
