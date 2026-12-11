<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'job_listings';

    private const INDEX = 'job_listings_company_title_order';

    public function up(): void
    {
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->string('title_sort_key')->nullable());

        $job = new class extends Model
        {
            public $timestamps = false;
        };
        $job->setTable(self::TABLE);
        foreach ($job->newQuery()->select('id', 'title')->lazyById(500) as $listing) {
            $listing->setAttribute('title_sort_key', strtolower($listing->getAttribute('title')))->save();
        }

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->index(['company_id', 'title_sort_key', 'id'], self::INDEX));
    }

    public function down(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
            $table->dropColumn('title_sort_key');
        });
    }
};
