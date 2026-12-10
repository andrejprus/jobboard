<?php

namespace App\Console\Commands\Resumes;

use App\Services\Applications\ApplicationDocuments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Console\Input\InputOption;

class RelocateApplicationDocuments extends Command
{
    protected $name = 'resumes:privatize';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.resumes.description'));
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('dry-run', null, InputOption::VALUE_NONE, __('console.resumes.dry_run')),
        ];
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $processed = 0;

        try {
            foreach (Storage::disk('public')->getDriver()->listContents('resumes', deep: true) as $entry) {
                if ($entry->isFile() && ApplicationDocuments::relocate($entry->path(), $dryRun)) {
                    $processed++;
                }
            }

            [$missingApplications, $updatedApplications] = $this->checkReferences('applications', 'resume_path', $dryRun);
            [$missingVersions, $updatedVersions] = $this->checkReferences('resume_versions', 'path', $dryRun);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($dryRun
            ? __('console.resumes.documents_ready', ['count' => $processed])
            : __('console.resumes.documents_moved', ['count' => $processed]));
        $updated = $updatedApplications + $updatedVersions;
        $this->info($dryRun
            ? __('console.resumes.references_ready', ['count' => $updated])
            : __('console.resumes.references_rewritten', ['count' => $updated]));
        if ($missingApplications + $missingVersions > 0) {
            $this->warn(__('console.resumes.unresolved', ['applications' => $missingApplications, 'versions' => $missingVersions]));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return array{int, int} */
    private function checkReferences(string $table, string $column, bool $dryRun): array
    {
        $missing = $updated = 0;
        $references = DB::table($table)->whereNotNull($column)->where($column, '<>', '')
            ->select(['id', $column])->lazyById(250);
        foreach ($references as $row) {
            $reference = $row->{$column};
            $path = ApplicationDocuments::canonicalLegacyPath($reference);
            if ($path === null || ! ApplicationDocuments::relocate($path, $dryRun)) {
                $missing++;
            } elseif ($path !== $reference) {
                $updated += $dryRun ? 1 : DB::table($table)->where('id', $row->id)->where($column, $reference)->update([$column => $path]);
            }
        }

        return [$missing, $updated];
    }
}
