<?php

namespace App\Console\Commands\Localization;

use Illuminate\Console\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Process\Process;

final class TranslationScanCommand extends Command
{
    protected $name = 'translations:scan';

    protected $aliases = ['translations:check', 'translations:sync'];

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.translation_scan.description'));
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('json', null, InputOption::VALUE_NONE, __('console.translation_scan.json')),
            new InputOption('write-usage', null, InputOption::VALUE_NONE, __('console.translation_scan.write_usage')),
            new InputOption('check-usage', null, InputOption::VALUE_NONE, __('console.translation_scan.check_usage')),
        ];
    }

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

        return (new Process($arguments, base_path(), ['APP_LOCALE' => app()->getLocale()], timeout: 60))->run(function (string $type, string $message): void {
            $this->output->write($message);
        });
    }
}
