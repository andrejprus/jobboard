<?php

namespace App\Console\Commands\Resumes;

use App\Services\Applications\ApplicationDocuments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class RelocateApplicationDocuments extends Command
{
    protected $signature = 'resumes:privatize {--dry-run : Verify public files and stored references without changing them}';

    protected $description = 'Move legacy resume files to the private disk and verify application and version references';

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

        $this->info($dryRun ? "{$processed} public document(s) ready to move." : "Moved {$processed} public document(s).");
        $updated = $updatedApplications + $updatedVersions;
        $this->info($dryRun ? "{$updated} reference(s) ready to rewrite." : "Rewrote {$updated} reference(s).");
        if ($missingApplications + $missingVersions > 0) {
            $this->warn("{$missingApplications} application and {$missingVersions} version reference(s) are unresolved.");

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
