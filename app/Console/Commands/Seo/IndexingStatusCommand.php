<?php

namespace App\Console\Commands\Seo;

use App\Services\Seo\Indexing\IndexingOutbox;
use Illuminate\Console\Command;

final class IndexingStatusCommand extends Command
{
    protected $signature = 'seo:indexing:status';

    public function handle(IndexingOutbox $outbox): int
    {
        $this->line(json_encode($outbox->status(), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
