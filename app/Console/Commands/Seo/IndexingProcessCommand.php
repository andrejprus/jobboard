<?php

namespace App\Console\Commands\Seo;

use App\Services\Seo\Indexing\IndexingOutbox;
use Illuminate\Console\Command;

final class IndexingProcessCommand extends Command
{
    protected $signature = 'seo:indexing:process {--limit=20}';

    public function handle(IndexingOutbox $outbox): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            $this->line(json_encode(['error' => 'invalid_limit'], JSON_THROW_ON_ERROR));

            return self::INVALID;
        }

        $result = $outbox->process($limit);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
