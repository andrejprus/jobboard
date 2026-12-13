<?php

namespace App\Console\Commands\Jobs;

use App\Actions\Jobs\ImportUztVacancies;
use App\Services\Jobs\UztFeed;
use Illuminate\Console\Command;
use Throwable;

final class ImportUztCommand extends Command
{
    protected $signature = 'jobs:import-uzt {--probe} {--dry-run}';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.uzt.description'));
    }

    public function handle(UztFeed $feed, ImportUztVacancies $import): int
    {
        try {
            $result = $this->option('probe') ? ['probe' => $feed->probe()] : $import->handle((bool) $this->option('dry-run'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $code = preg_match('/^uzt_[a-z_]+$/D', $e->getMessage()) ? $e->getMessage() : class_basename($e);
            $this->error($code);

            return self::FAILURE;
        }
    }
}
