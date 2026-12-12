<?php

namespace App\Console\Commands\JobCategories;

use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Settings\EscoDataset;
use Database\Seeders\OccupationCatalogSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ImportEscoCommand extends Command
{
    protected $name = 'taxonomy:import-esco';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.taxonomy.import'));
    }

    protected function getOptions(): array
    {
        return [
            new InputOption('dry-run', null, InputOption::VALUE_NONE, __('console.lpk.dry-run')),
            new InputOption('source', null, InputOption::VALUE_REQUIRED, __('console.taxonomy.source'), 'database/data/occupations'),
            new InputOption('locale', null, InputOption::VALUE_REQUIRED, __('console.taxonomy.locale')),
        ];
    }

    public function handle(OccupationRelease $release, OccupationCatalogSeeder $seeder): int
    {
        $locale = $this->option('locale');
        if ($locale !== null && ! in_array($locale, LpkDataset::locales(), true)) {
            $this->error(__('console.taxonomy.locale'));

            return self::INVALID;
        }
        $source = (string) $this->option('source');
        $directory = realpath(Str::startsWith($source, DIRECTORY_SEPARATOR) ? $source : base_path($source));
        if ($directory === false || ! is_file($directory.'/esco-manifest.json')) {
            $this->error(__('console.taxonomy.source'));

            return self::INVALID;
        }
        $data = $release->inspect(EscoDataset::open($directory));
        $dryRun = (bool) $this->option('dry-run');
        if (! $dryRun) {
            $seeder->setContainer(app())->__invoke(['datasetPath' => $directory, 'locale' => $locale]);
        }
        $this->output->writeln(json_encode(['dry_run' => $dryRun, 'locale' => $locale, ...$data],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
