<?php

namespace App\Console\Commands\Localization;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

final class TranslationScanCommand extends Command
{
    protected $signature = 'translations:scan {--json : Print references and findings as JSON}';

    protected $aliases = ['translations:check', 'translations:sync'];

    protected $description = 'Check catalog syntax, parameters and references in PHP, Blade, Vue and TypeScript';

    public function handle(): int
    {
        $arguments = ['node', 'tools/localization/audit.mjs', '--php'];
        if ($this->option('json')) {
            $arguments[] = '--report';
        }

        return (new Process($arguments, base_path(), timeout: 60))->run(function (string $type, string $message): void {
            $this->output->write($message);
        });
    }
}
