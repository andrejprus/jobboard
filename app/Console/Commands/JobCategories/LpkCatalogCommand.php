<?php

namespace App\Console\Commands\JobCategories;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Queries\JobCategories\LpkCoverage;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Console\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class LpkCatalogCommand extends Command
{
    protected $name = 'jobboard:lpk';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.lpk.description'));
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return array_map(static fn (string $key): InputOption => new InputOption($key, null, InputOption::VALUE_NONE, __('console.lpk.'.$key)), [
            'check', 'dry-run', 'apply', 'sync-missing', 'installed', 'export',
        ]);
    }

    public function handle(ImportLpkCatalog $import, LpkCoverage $coverage): int
    {
        $modes = array_filter(['check', 'dry-run', 'apply', 'sync-missing', 'export'], fn (string $key): bool => (bool) $this->option($key));
        if (count($modes) > 1 || ($this->option('installed') && ($this->option('apply') || $this->option('sync-missing') || $this->option('dry-run')))) {
            $this->error(__('console.lpk.mode'));

            return self::INVALID;
        }
        $locales = LpkDataset::locales();
        $dataset = LpkDataset::read($locales);
        if ($dataset->issues || $this->option('check') || $this->option('installed') || $this->option('export')) {
            $report = $coverage->inspect($dataset, $locales, (bool) $this->option('installed'), (bool) $this->option('export'));
        } else {
            $report = $import->run($dataset, dryRun: ! $this->option('apply') && ! $this->option('sync-missing'), missingOnly: (bool) $this->option('sync-missing'));
        }
        $this->output->writeln(json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        if (! empty($report['issues']) || ! empty($report['conflicts'])) {
            return self::FAILURE;
        }
        if ($this->option('check')) {
            $this->info('LPK OK');
        }

        return self::SUCCESS;
    }
}
