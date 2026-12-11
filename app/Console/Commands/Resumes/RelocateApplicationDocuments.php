<?php

namespace App\Console\Commands\Resumes;

use App\Models\Applications\Application;
use App\Models\Resumes\ResumeVersion;
use App\Services\Applications\ApplicationDocuments;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

            [$missingApplications, $updatedApplications] = $this->checkReferences(Application::query(), 'resume_path', $dryRun);
            [$missingVersions, $updatedVersions] = $this->checkReferences(ResumeVersion::query(), 'path', $dryRun);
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

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $records
     * @return array{int, int}
     */
    private function checkReferences(Builder $records, string $column, bool $dryRun): array
    {
        $missing = $updated = 0;
        $model = $records->getModel();
        $references = (clone $records)->whereNotNull($column)->where($column, '<>', '')
            ->select([$model->getKeyName(), $column])->lazyById(250);
        foreach ($references as $row) {
            $reference = $row->{$column};
            $path = ApplicationDocuments::canonicalLegacyPath($reference);
            if ($path === null || ! ApplicationDocuments::relocate($path, $dryRun)) {
                $missing++;
            } elseif ($path !== $reference) {
                $updated += $dryRun ? 1 : $model::withoutTimestamps(fn () => (clone $records)
                    ->whereKey($row->getKey())->where($column, $reference)->update([$column => $path]));
            }
        }

        return [$missing, $updated];
    }
}
