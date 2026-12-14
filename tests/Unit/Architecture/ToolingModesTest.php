<?php

namespace Tests\Unit\Architecture;

use JobBoard\Architecture\BackendArchitecture;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../../../tools/architecture/backend.php';

final class ToolingModesTest extends TestCase
{
    private function runCli(string ...$arguments): Process
    {
        $process = new Process([PHP_BINARY, ...$arguments], dirname(__DIR__, 3));
        $process->run();

        return $process;
    }

    public function test_generator_modes_and_nonwriting_failure_paths(): void
    {
        $probe = 'echo json_encode(require "tools/api/check-mode.php");';
        self::assertSame('true', $this->runCli('-r', $probe, '--', '--check')->getOutput());
        self::assertSame('false', $this->runCli('-r', $probe)->getOutput());
        self::assertSame(2, $this->runCli('-r', 'unset($_SERVER["argv"]);'.$probe)->getExitCode());
        self::assertSame(2, $this->runCli('-r', $probe, '--', '--chek')->getExitCode());
        foreach (['api/openapi', 'api/client-routes', 'enums/generate', 'validation/client-rules'] as $name) {
            $script = 'tools/'.$name.'.php';
            $bad = $this->runCli($script, '--check', '--invalid');
            self::assertSame(2, $bad->getExitCode());
            self::assertStringContainsString('--check', $bad->getErrorOutput());
            $valid = $this->runCli($script, '--check');
            self::assertSame(0, $valid->getExitCode(), $valid->getErrorOutput());
        }
    }

    public function test_archive_and_media_inputs_are_checked_before_writes(): void
    {
        foreach ([
            ['tools/avatars/prepare-tabler.php', 'inventory'],
            ['tools/avatars/prepare-tabler.php', 'prepare', 'missing', 'missing'],
            ['tools/avatars/verify-catalog.php', 'one', 'two'],
            ['tools/media/prepare-category.php'],
            ['tools/media/prepare-category.php', 'invalid category', 'missing'],
            ['tools/testing/database-audit.php'],
            ['tools/architecture/backend.php', '--json', 'extra'],
        ] as $invalid) {
            self::assertNotSame(0, $this->runCli(...$invalid)->getExitCode());
        }
        foreach (['tools/avatars/verify-prepare-tabler.php', 'tools/avatars/verify-catalog.php'] as $script) {
            $result = $this->runCli($script);
            self::assertSame(0, $result->getExitCode(), $result->getErrorOutput());
        }
    }

    public function test_ast_reports_only_known_http_transport_and_flags_raw_payload_after_modifiers(): void
    {
        $inspector = new BackendArchitecture(['App\Models\Users\User' => []]);
        $bad = $inspector->inspectLayerBoundary('app/Actions/Example.php', <<<'SRC'
            <?php
            namespace Fixture;
            use Illuminate\Http\Request as Input;
            use Illuminate\Support\Facades\Response as Factory;
            class Example {
                public function make($candidate) {
                    $candidate->request();
                    $fn = fn (?Input $request) => $request;
                    $payload = response();
                    $other = new Input();
                    return Factory::json([]);
                }
            }
            SRC);
        self::assertSame(array_fill(0, 4, 'action-http-transport'), array_column($bad, 'rule'));
        $bad = $inspector->inspect('app/Http/Controllers/Example.php', <<<'SRC'
            <?php
            namespace Fixture;
            class Example {
                public function make(\App\Models\Users\User $person) {
                    if ($person->suspended) { return null; }
                    return response()->json(['actor' => $person])->setStatusCode(201)->withHeaders([]);
                }
            }
            SRC);
        self::assertSame(['raw-eloquent-response'], array_column($bad, 'rule'));
    }
}
