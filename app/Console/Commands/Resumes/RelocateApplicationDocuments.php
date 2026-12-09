<?php

namespace App\Console\Commands\Resumes;

use App\Models\Applications\Application;
use App\Services\Applications\ApplicationDocuments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class RelocateApplicationDocuments extends Command
{
    protected $signature = 'resumes:privatize';

    protected $description = 'Move publicly served application documents to the private disk';

    public function handle(): int
    {
        $missing = 0;
        $processed = 0;

        try {
            foreach (Storage::disk('public')->allFiles('resumes') as $path) {
                if (ApplicationDocuments::relocate($path)) {
                    $processed++;
                }
            }

            Application::select(['id', 'resume_path'])->chunkById(250, function ($applications) use (&$missing): void {
                foreach ($applications as $application) {
                    if ($application->resume_path !== '' && ! ApplicationDocuments::relocate($application->resume_path)) {
                        $missing++;
                    }
                }
            });
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Moved {$processed} public document(s).");
        if ($missing > 0) {
            $this->warn("{$missing} application reference(s) have no document on either disk.");
        }

        return self::SUCCESS;
    }
}
