<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recruitment_notification_reads', static function (Blueprint $table): void {
            $table->string('source', 12)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->index(['user_id', 'company_id', 'source', 'source_id'], 'recruitment_notification_source_idx');
        });

        $reads = new class extends Model
        {
            protected $table = 'recruitment_notification_reads';

            public $timestamps = false;
        };
        $markers = $reads->newQuery()->orderBy('user_id')->orderBy('company_id')->orderBy('notification_key');
        $cursor = null;
        do {
            $batch = (clone $markers)->cursorPaginate(150, cursorName: 'read_marker_backfill', cursor: $cursor);
            $rows = [];
            foreach ($batch as $marker) {
                if (preg_match('/\A(application|event|task|notice)-([1-9][0-9]{0,18})\z/D', $marker->notification_key, $parts) === 1
                    && filter_var($parts[2], FILTER_VALIDATE_INT) !== false) {
                    $rows[] = [...$marker->getAttributes(), 'source' => $parts[1], 'source_id' => (int) $parts[2]];
                }
            }
            $reads->newQuery()->upsert($rows, ['user_id', 'company_id', 'notification_key'], ['source', 'source_id']);
            $cursor = $batch->nextCursor();
        } while ($cursor !== null);
    }

    public function down(): void
    {
        Schema::table('recruitment_notification_reads', static function (Blueprint $table): void {
            $table->dropIndex('recruitment_notification_source_idx');
            $table->dropColumn(['source', 'source_id']);
        });
    }
};
