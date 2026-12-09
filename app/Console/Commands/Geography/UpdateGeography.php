<?php

namespace App\Console\Commands\Geography;

use App\Actions\Geography\ImportGeographyAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

final class UpdateGeography extends Command
{
    protected $signature = 'geography:update
        {--path= : Prepared dataset directory, or empty staging directory with --refresh}
        {--refresh : Prepare a fresh dataset from the upstream sources}
        {--cache= : Download cache directory for source preparation}
        {--dry-run : Validate and report without committing database changes}
        {--json : Print the per-country report as JSON}';

    protected $description = 'Validate and import a geography dataset with a per-country change report';

    public function handle(ImportGeographyAction $import): int
    {
        try {
            $path = $this->option('path');
            if ($this->option('refresh')) {
                $path = $this->prepare($path);
            }
            $report = $import->run($path, dryRun: (bool) $this->option('dry-run'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info($this->option('dry-run') ? 'Geography validated. Database changes would be:' : 'Geography imported.');
        $this->table(
            ['Code', 'Countries +/~', 'Regions +/~', 'Settlements +/~', 'Cities', 'Translations', 'Skipped', 'Duplicates', 'Links corrected local/source'],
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
            throw new RuntimeException('Source preparation requires an empty staging directory.');
        }

        $command = ['python3', base_path('tools/geography/prepare.py'), '--output', $path];
        if ($cache = $this->option('cache')) {
            array_push($command, '--cache', $cache);
        }

        $result = Process::timeout(3600)->run($command);
        if ($result->failed()) {
            throw new RuntimeException('Geography source preparation failed. '.trim($result->errorOutput() ?: $result->output()));
        }

        if (! $this->option('json')) {
            $this->info("Prepared geography at {$path}.");
        }

        return $path;
    }
}
