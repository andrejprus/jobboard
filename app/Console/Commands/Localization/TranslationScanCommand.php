<?php

namespace App\Console\Commands\Localization;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

final class TranslationScanCommand extends Command
{
    protected $signature = 'translations:scan
        {--json : Print references and findings as JSON}
        {--write-usage : Generate the source location registry}
        {--check-usage : Check the generated source location registry}';

    protected $aliases = ['translations:check', 'translations:sync'];

    protected $description = 'Check catalog syntax, parameters and references in PHP, Blade, Vue and TypeScript';

    public function handle(): int
    {
        $arguments = ['node', 'tools/localization/audit.mjs', '--php'];
        if ($this->option('json')) {
            $arguments[] = '--report';
        }
        if ($this->option('check-usage')) {
            $arguments[] = '--check-usage';
        } elseif ($this->option('write-usage') || $this->input->getFirstArgument() === 'translations:sync') {
            $arguments[] = '--write-usage';
        }

        return (new Process($arguments, base_path(), timeout: 60))->run(function (string $type, string $message): void {
            $this->output->write($message);
        });
    }
}
