<?php

namespace App\Console\Commands\Localization;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Console\Input\InputOption;

final class EnumSyncCommand extends Command
{
    protected $name = 'enums:sync';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.enum_sync.description'));
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('check', null, InputOption::VALUE_NONE, __('console.enum_sync.check')),
        ];
    }

    public function handle(): int
    {
        $command = [PHP_BINARY, base_path('tools/enums/generate.php')];
        if ($this->option('check')) {
            $command[] = '--check';
        }

        $result = Process::env(['APP_LOCALE' => app()->getLocale()])->run($command);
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
