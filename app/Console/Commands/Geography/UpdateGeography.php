<?php

namespace App\Console\Commands\Geography;

use App\Actions\Geography\ImportGeographyAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Input\InputOption;

final class UpdateGeography extends Command
{
    protected $name = 'geography:update';

    protected $aliases = ['geography:validate', 'geography:import'];

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.geography.description'));
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('path', null, InputOption::VALUE_OPTIONAL, __('console.geography.path')),
            new InputOption('refresh', null, InputOption::VALUE_NONE, __('console.geography.refresh')),
            new InputOption('cache', null, InputOption::VALUE_OPTIONAL, __('console.geography.cache')),
            new InputOption('country', null, InputOption::VALUE_REQUIRED, __('console.geography.country')),
            new InputOption('dry-run', null, InputOption::VALUE_NONE, __('console.geography.dry_run')),
            new InputOption('json', null, InputOption::VALUE_NONE, __('console.geography.json')),
        ];
    }

    public function handle(ImportGeographyAction $import): int
    {
        $dryRun = $this->option('dry-run') || $this->input->getFirstArgument() === 'geography:validate';
        try {
            $path = $this->option('path');
            if ($this->option('refresh')) {
                $path = $this->prepare($path);
            }
            $report = $import->run($path, dryRun: $dryRun, country: $this->option('country'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info($dryRun ? __('console.geography.validated') : __('console.geography.imported'));
        $this->table(
            [
                __('console.geography.headings.code'),
                __('console.geography.headings.countries'),
                __('console.geography.headings.regions'),
                __('console.geography.headings.settlements'),
                __('console.geography.headings.cities'),
                __('console.geography.headings.translations'),
                __('console.geography.headings.skipped'),
                __('console.geography.headings.duplicates'),
                __('console.geography.headings.corrected_links'),
            ],
            collect($report)->map(fn (array $row, string $code): array => [
                $code,
                $row['countries']['inserted'].'/'.$row['countries']['updated'],
                $row['regions']['inserted'].'/'.$row['regions']['updated'],
                $row['cities']['inserted'].'/'.$row['cities']['updated'],
                $row['types']['city'] ?? 0,
                $row['translations'],
                $row['skipped'],
                $row['duplicates'],
                $row['corrected_links'].'/'.$row['source_corrected_links'],
            ])->values()->all(),
        );

        return self::SUCCESS;
    }

    private function prepare(?string $path): string
    {
        $path ??= storage_path('app/geography/refresh-'.Str::uuid());
        File::ensureDirectoryExists($path);
        if (! File::isEmptyDirectory($path)) {
            throw new RuntimeException(__('console.geography.empty_staging'));
        }

        $command = ['python3', base_path('tools/geography/prepare.py'), '--output', $path];
        if ($cache = $this->option('cache')) {
            array_push($command, '--cache', $cache);
        }

        $result = Process::timeout(3600)->run($command);
        if ($result->failed()) {
            $details = trim($result->errorOutput() ?: $result->output());

            throw new RuntimeException(trim(__('console.geography.prepare_failed', ['details' => $details])));
        }

        if (! $this->option('json')) {
            $this->info(__('console.geography.prepared', ['path' => $path]));
        }

        return $path;
    }
}
