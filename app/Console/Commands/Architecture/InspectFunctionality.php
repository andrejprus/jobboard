<?php

namespace App\Console\Commands\Architecture;

use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

abstract class InspectFunctionality extends Command
{
    protected const string OPTIONS = ' {--quick} {--full} {--dry-run} {--report=} {--ci}';

    protected const ?string STAGE = null;

    public function handle(): int
    {
        $mode = substr((string) $this->getName(), strlen('jobboard:'));
        $scan = ['tools/restrictions/check.mjs', $mode];
        $options = $this->options();
        if (static::STAGE === null) {
            if ($options['json'] ?? false) {
                $scan[] = '--json';
            }

            return $this->inspect($scan);
        }

        // Preserve the registered stage, including report handling and its failure status.
        $stage = ['tools/execution/protocol.mjs', 'run', '--stage='.static::STAGE];
        foreach (['quick', 'full', 'dry-run', 'report', 'ci'] as $name) {
            $value = $options[$name];
            if ($value === true || is_string($value)) {
                $stage[] = '--'.$name.(is_string($value) ? '='.$value : '');
            }
        }

        if ($options['dry-run']) {
            return $this->inspect($stage);
        }

        $result = $this->inspect($stage);
        $findings = $this->inspect($scan);

        return $result ?: $findings;
    }

    /** @param list<string> $arguments */
    private function inspect(array $arguments): int
    {
        $process = new Process(['node', ...$arguments], base_path(), ['PHP_BIN' => PHP_BINARY], timeout: null);

        return $process->run(function (string $stream, string $message): void {
            $output = $stream === Process::ERR ? $this->getOutput()->getErrorStyle() : $this->getOutput();
            $output->write($message, false, OutputInterface::OUTPUT_RAW);
        });
    }
}
