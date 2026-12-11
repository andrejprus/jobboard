<?php

namespace App\Console\Commands\Seo;

use App\Services\Seo\Indexing\IndexingOutbox;
use Illuminate\Console\Command;

final class IndexingRetryCommand extends Command
{
    protected $signature = 'seo:indexing:retry {id?}';

    public function handle(IndexingOutbox $outbox): int
    {
        $id = $this->argument('id');
        $request = $id === null ? null : filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($request === false) {
            $this->line(json_encode(['error' => 'invalid_id'], JSON_THROW_ON_ERROR));

            return self::INVALID;
        }

        $this->line(json_encode(['retried' => $outbox->retry($request)], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
