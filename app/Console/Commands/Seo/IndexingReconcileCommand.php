<?php

namespace App\Console\Commands\Seo;

use App\Actions\Seo\Indexing\QueueJobIndexing;
use Illuminate\Console\Command;

final class IndexingReconcileCommand extends Command
{
    protected $signature = 'seo:indexing:reconcile {--after-id=0} {--limit=100}';

    public function handle(QueueJobIndexing $queue): int
    {
        $afterId = filter_var($this->option('after-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 250]]);
        if ($afterId === false || $limit === false) {
            $this->line(json_encode(['error' => 'invalid_cursor_or_limit'], JSON_THROW_ON_ERROR));

            return self::INVALID;
        }

        $result = $queue->backfill($afterId, $limit);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return $result['reason'] === null ? self::SUCCESS : self::FAILURE;
    }
}
