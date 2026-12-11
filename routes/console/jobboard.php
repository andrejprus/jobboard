<?php

use App\Queries\Settings\SystemDatasetStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

$runJobBoardTool = static function (Command $command, array $script): int {
    foreach ($command->getDefinition()->getOptions() as $name => $definition) {
        if (in_array($name, ['help', 'silent', 'quiet', 'verbose', 'version', 'ansi', 'no-ansi', 'no-interaction', 'env'], true)) {
            continue;
        }
        $option = $command->option($name);
        if ($option === true) {
            $script[] = '--'.$name;
        } elseif (is_string($option)) {
            $script[] = '--'.$name.'='.$option;
        } elseif (is_array($option)) {
            foreach ($option as $value) {
                $script[] = '--'.$name.'='.$value;
            }
        }
    }

    $process = new Process(['node', ...$script], base_path(), ['PHP_BIN' => PHP_BINARY], timeout: null);
    if ($script[0] === 'tools/execution/protocol.mjs' && in_array($script[1], ['init', 'status', 'plan', 'next', 'resume', 'report'], true)) {
        $status = $process->run();
        $command->getOutput()->write($process->getOutput(), false, OutputInterface::OUTPUT_RAW);
        $command->getOutput()->getErrorStyle()->write($process->getErrorOutput(), false, OutputInterface::OUTPUT_RAW);

        return $status;
    }

    return $process->run(static function (string $stream, string $message) use ($command): void {
        $command->getOutput()->write($message, false, OutputInterface::OUTPUT_RAW);
    });
};

$qualityOptions = ' {--quick} {--full} {--strict} {--ci} {--gate=*} {--list} {--dry-run} {--stop-on-failure} {--continue-on-failure} {--report=} {--dashboard-report=}';
$stageOptions = ' {--stage=} {--task=} {--quick} {--full} {--dry-run} {--stop-on-failure} {--continue-on-failure} {--report=} {--ci}';
$commands = [
    'jobboard:check'.$qualityOptions => [['tools/execution/quality.mjs'], 'Run the JobBoard quality gates'],
    'jobboard:execution:run'.$stageOptions => [['tools/execution/protocol.mjs', 'run'], 'Run checks for a registered stage or task'],
    'jobboard:execution:verify'.$stageOptions => [['tools/execution/protocol.mjs', 'verify'], 'Verify the registry or run checks for a stage or task'],
    'jobboard:execution:init' => [['tools/execution/protocol.mjs', 'init'], 'Validate the task registry and initialize the reports directory'],
    'jobboard:execution:status' => [['tools/execution/protocol.mjs', 'status'], 'Report the current execution status'],
    'jobboard:execution:plan' => [['tools/execution/protocol.mjs', 'plan'], 'List registered tasks, dependencies, and stage checks'],
    'jobboard:execution:next' => [['tools/execution/protocol.mjs', 'next'], 'Select an available task by priority and dependencies'],
    'jobboard:execution:resume' => [['tools/execution/protocol.mjs', 'resume'], 'Show the next task and recent check results'],
    'jobboard:execution:report {--report=}' => [['tools/execution/protocol.mjs', 'report'], 'Report the registry and recorded evidence'],
    'jobboard:testing:prepare {--json}' => [['tools/testing/testing.mjs', 'prepare'], 'Prepare and migrate a fresh SQLite fixture'],
    'jobboard:testing:verify {--fixture=} {--json}' => [['tools/testing/testing.mjs', 'verify'], 'Verify the effective environment and SQLite fixture'],
    'jobboard:database:integrity {--fixture=} {--json}' => [['tools/testing/testing.mjs', 'verify'], 'Check integrity and foreign keys of a prepared SQLite fixture'],
    'jobboard:api:benchmark {--route=} {--iterations=} {--job-scale=} {--dry-run} {--ci}' => [['tools/execution/protocol.mjs', 'benchmark'], 'Measure a supported named API route on generated fixtures'],
    'jobboard:platform:audit {--full} {--strict} {--ci} {--dry-run} {--report=} {--dashboard-report=}' => [['tools/execution/protocol.mjs', 'platform-audit'], 'Audit platform coverage, system data, permissions and localization'],
];

foreach (['check', 'eloquent', 'raw-sql', 'table-names', 'relationships', 'queries'] as $check) {
    Artisan::command('jobboard:architecture:'.$check, function () use ($check): int {
        $process = new Process([PHP_BINARY, 'tools/architecture/check-database.php', $check === 'check' ? 'eloquent' : $check], base_path());

        return $process->run(function (string $stream, string $message): void {
            $output = $stream === Process::ERR ? $this->getOutput()->getErrorStyle() : $this->getOutput();
            $output->write($message, false, OutputInterface::OUTPUT_RAW);
        });
    })->purpose('Check JobBoard database architecture for '.$check);
}

foreach (['tokens', 'coverage', 'contrast'] as $check) {
    $commands['jobboard:design:'.$check.' {--quick} {--full} {--dry-run} {--report=} {--ci}'] = [
        ['tools/execution/protocol.mjs', 'run', '--stage=platform-theme-defaults'], 'Verify editable colors against the compiled light palette and contrast rules',
    ];
}

foreach ([
    'relationships' => 'Inspect declared foreign keys in a prepared SQLite fixture',
    'indexes' => 'Inspect indexes and the application lookup plan in a prepared SQLite fixture',
    'duplicates' => 'Check JobBoard business keys for duplicates in a prepared SQLite fixture',
    'enum-values' => 'Check stored enum values in a prepared SQLite fixture',
    'orphaned-records' => 'Count orphaned records for declared foreign keys in a prepared SQLite fixture',
] as $check => $description) {
    $commands['jobboard:database:'.$check.' {--fixture=} {--json}'] = [['tools/testing/testing.mjs', $check], $description];
}

foreach (['check', 'coverage', 'routes', 'translations', 'icons', 'relationships', 'permissions'] as $check) {
    $commands['jobboard:menus:'.$check.' {--menu=} {--json}'] = [
        ['tools/execution/navigation.mjs', $check === 'coverage' ? 'check' : $check], 'Verify registered frontend navigation '.$check,
    ];
}

foreach ([
    'environment:check' => 'environment',
    'audit' => 'audit', 'audit:architecture' => 'backend', 'audit:routes' => 'audit', 'audit:database' => 'database',
    'audit:api' => 'api', 'audit:security' => 'security', 'audit:translations' => 'translations', 'audit:enums' => 'enums',
    'audit:dependencies' => 'dependencies', 'security:check' => 'security', 'storage:audit' => 'storage', 'permissions:check' => 'permissions',
    'architecture:check' => 'backend', 'validation:check' => 'validation', 'validation:benchmark' => 'validation-benchmark',
    'database:check' => 'database', 'seo:check' => 'seo',
    'seo:sitemap' => 'seo-sitemap', 'seo:structured-data' => 'seo-structured-data',
    'seo:hreflang' => 'seo-hreflang', 'seo:canonical' => 'seo-canonical',
    'search:check' => 'candidate-search', 'matching:check' => 'candidate-search',
    'recruitment:check' => 'ats', 'messages:integrity' => 'messaging', 'notifications:check' => 'notifications',
    'notifications:translations' => 'translations', 'analytics:check' => 'analytics', 'reports:check' => 'reports',
    'api:check' => 'api', 'factories:check' => 'factories', 'seeders:check' => 'seeders',
    'seeders:idempotency' => 'seeder-idempotency',
    'design:check' => 'platform-theme', 'design:themes' => 'platform-theme',
    'pages:check' => 'platform-pages', 'pages:sections' => 'platform-pages',
    'forms:check' => 'platform-forms', 'forms:validation' => 'platform-forms',
    'fields:check' => 'platform-fields', 'fields:coverage' => 'platform-fields', 'forms:translations' => 'platform-fields',
    'deploy:check' => 'deployment', 'deploy:preflight' => 'deployment', 'deploy:report' => 'deployment',
    'backup:check' => 'backup', 'backup:verify' => 'backup',
] as $alias => $stage) {
    $commands['jobboard:'.$alias.' {--quick} {--full} {--dry-run} {--report=} {--ci}'] = [
        ['tools/execution/protocol.mjs', 'run', '--stage='.$stage], 'Run registered checks for '.$stage,
    ];
}

foreach ($commands as $signature => [$script, $description]) {
    Artisan::command($signature, function () use ($runJobBoardTool, $script): int {
        return $runJobBoardTool($this, $script);
    })->purpose($description);
}

foreach ([
    'coverage {--json}' => 'Check configured system seed keys in the installed database',
    'sync {--dry-run} {--json}' => 'Preview missing system seed keys without changing the database',
] as $signature => $description) {
    Artisan::command('jobboard:seeders:'.$signature, function (SystemDatasetStatus $status): int {
        $preview = $this->getName() === 'jobboard:seeders:sync';
        if ($preview && ! $this->option('dry-run')) {
            $this->error('Specify --dry-run to preview missing records.');

            return Command::INVALID;
        }

        $result = $status->read();
        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['Dataset', 'Version', 'Expected', 'Present', 'Missing'], array_map(
                static fn (array $dataset): array => [$dataset['code'], $dataset['version'], $dataset['expected'], $dataset['present'], implode(', ', $dataset['missing'])],
                $result['datasets'],
            ));
        }

        return $preview || $result['complete'] ? Command::SUCCESS : Command::FAILURE;
    })->purpose($description);
}
