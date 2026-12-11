<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'job_listings';

    private const INDEX = 'job_listings_publication_order';

    private const DISCOVERY_INDEXES = [
        'job_discovery_category' => ['category_id', 'status', 'moderation_status', 'is_draft', 'archived_at', 'paused_at'],
        'job_discovery_company' => ['company_id', 'status', 'moderation_status', 'is_draft', 'archived_at', 'paused_at'],
        'job_discovery_publication' => ['status', 'moderation_status', 'is_draft', 'archived_at', 'paused_at', 'publication_order_at', 'id'],
    ];

    public function up(): void
    {
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->timestamp('publication_order_at')->nullable());
        $job = new class extends Model
        {
            public $timestamps = false;
        };
        $job->setTable(self::TABLE);
        foreach ($job->newQuery()->lazyById(500, column: 'id') as $row) {
            $row->setAttribute('publication_order_at', $row->published_at ?? $row->created_at)->save();
        }
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->index(['publication_order_at', 'id'], self::INDEX);
            foreach (self::DISCOVERY_INDEXES as $index => $columns) {
                $table->index($columns, $index);
            }
        });
    }

    public function down(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
            foreach (array_keys(self::DISCOVERY_INDEXES) as $index) {
                $table->dropIndex($index);
            }
            $table->dropColumn('publication_order_at');
        });
    }
};
