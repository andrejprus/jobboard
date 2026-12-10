<?php

namespace App\Console\Commands\Localization;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

final class EnumSyncCommand extends Command
{
    protected $signature = 'enums:sync {--check : Check generated TypeScript without writing it}';

    protected $description = 'Verify localized enum coverage and synchronize TypeScript with PHP';

    public function handle(): int
    {
        $command = [PHP_BINARY, base_path('tools/enums/generate.php')];
        if ($this->option('check')) {
            $command[] = '--check';
        }

        $result = Process::run($command);
        $output = trim($result->output());
        if ($output !== '') {
            $this->line($output);
        }
        $errors = trim($result->errorOutput());
        if ($errors !== '') {
            $this->error($errors);
        }

        return $result->exitCode() ?? self::FAILURE;
    }
}
