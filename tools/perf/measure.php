#!/usr/bin/env php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * In-process performance harness for the job board API.
 *
 *   php tools/perf/measure.php --label=before --out=docs/perf/results-before.json --explain
 *
 * Boots the Laravel app once, builds the deterministic dataset in a temporary SQLite file
 * (tools/perf/dataset.php), then sends every request of tools/perf/endpoints.php through
 * Illuminate\Contracts\Http\Kernel::handle() - no web server. Read tools/perf/README.md.
 *
 * Options (all optional):
 *   --label=<name>      label stored in the results (default "run"); names plans-<label>.txt
 *   --out=<file>        write the results as JSON (relative paths resolve against the project root)
 *   --runs=<n>          timed runs per endpoint after one warmup run (default 5); medians are reported
 *   --job-scale=<n>     1 or 2. Scale the vacancy and application corpus (default 1)
 *   --explain           also write EXPLAIN QUERY PLAN of every distinct statement to docs/perf/plans-<label>.txt
 *   --endpoint=<text>   only endpoints whose name or path contains <text> (comma separated list allowed)
 *   --api=v1            use path_v1 instead of path; entries without a path_v1 are skipped
 *   --keep-db           keep the temporary directory (database, uploads) and print its location
 *   --dataset-only      build the dataset, print its summary and exit
 *   --dump-sql          print every SQL statement of every run (warmup and timed) to stderr
 *   --quiet             no progress output
 *   --strict            fail on unexpected response status, isolation changes or missing output
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "measure.php is a command line tool.\n");
    exit(1);
}
if (PHP_VERSION_ID < 80300) {
    fwrite(STDERR, 'PHP 8.3+ is required (found '.PHP_VERSION.").\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
chdir($root);
require __DIR__.'/dataset.php';

// ---------------------------------------------------------------------------- options

$opts = ['label' => 'run', 'out' => null, 'runs' => 5, 'job-scale' => '1', 'explain' => false, 'endpoint' => null, 'api' => 'legacy', 'keep-db' => false, 'dataset-only' => false, 'dump-sql' => false, 'quiet' => false, 'help' => false, 'strict' => false];
foreach (array_slice($argv, 1) as $arg) {
    if (! preg_match('/^--([a-z-]+)(?:=(.*))?$/', $arg, $m) || ! array_key_exists($m[1], $opts)) {
        fwrite(STDERR, "Unknown argument: {$arg} (see --help)\n");
        exit(2);
    }
    $opts[$m[1]] = array_key_exists(2, $m) ? $m[2] : true;
}
if ($opts['help']) {
    $source = (string) file_get_contents(__FILE__);
    preg_match('#/\*\*(.*?)\*/#s', $source, $doc);
    echo preg_replace('#^ ?\* ?#m', '', trim($doc[1] ?? '')), "\n";
    exit(0);
}
if (! preg_match('/^[A-Za-z0-9._-]+$/', (string) $opts['label'])) {
    fwrite(STDERR, "--label may only contain letters, digits, dot, dash and underscore.\n");
    exit(2);
}
$runs = filter_var($opts['runs'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 200]]);
if ($runs === false) {
    fwrite(STDERR, "--runs must be an integer between 1 and 200.\n");
    exit(2);
}
if (! in_array($opts['api'], ['legacy', 'v1'], true)) {
    fwrite(STDERR, "--api must be v1 (or omitted).\n");
    exit(2);
}
if (! in_array($opts['job-scale'], ['1', '2'], true)) {
    fwrite(STDERR, "--job-scale must be 1 or 2.\n");
    exit(2);
}
$jobScale = (int) $opts['job-scale'];
$quiet = (bool) $opts['quiet'];
$say = static function (string $line) use ($quiet): void {
    if (! $quiet) {
        fwrite(STDERR, $line."\n");
    }
};

// ---------------------------------------------------------------------------- small helpers

function perf_git(string $root, array $args): ?string
{
    $process = @proc_open(array_merge(['git', '-C', $root], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        return null;
    }
    $out = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return proc_close($process) === 0 ? rtrim($out) : null;
}

/** @return array<string, string> relative path => "size:mtime" */
function perf_snapshot(string $root, array $dirs): array
{
    $out = [];
    foreach ($dirs as $dir) {
        $base = $root.DIRECTORY_SEPARATOR.$dir;
        if (! is_dir($base)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $out[str_replace('\\', '/', $dir).'/'.str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1))] = $file->getSize().':'.$file->getMTime();
            }
        }
    }
    ksort($out);

    return $out;
}

/** @return list<string> */
function perf_snapshot_diff(array $before, array $after): array
{
    $changes = [];
    foreach ($after as $path => $sig) {
        if (! isset($before[$path])) {
            $changes[] = "added {$path}";
        } elseif ($before[$path] !== $sig) {
            $changes[] = "changed {$path}";
        }
    }
    foreach (array_diff_key($before, $after) as $path => $_) {
        $changes[] = "removed {$path}";
    }

    return $changes;
}

function perf_median(array $values): float
{
    sort($values);
    $n = count($values);

    return $n === 0 ? 0.0 : ($n % 2 ? (float) $values[intdiv($n, 2)] : ($values[intdiv($n, 2) - 1] + $values[intdiv($n, 2)]) / 2);
}

function perf_elapsed_percentiles(array $samples): array
{
    sort($samples);
    $last = count($samples) - 1;

    return [
        'p50' => round(perf_median($samples), 2),
        'p95' => round($samples[(int) ceil(0.95 * count($samples)) - 1], 2),
        'p99' => round($samples[min($last, (int) ceil(0.99 * count($samples)) - 1)], 2),
    ];
}

/** @return array{distinct: int, duplicates: int, duplicates_exact: int, top_repeated: list<array{count: int, sql: string}>} */
function perf_summarize_queries(array $queries): array
{
    $bySql = [];
    $exact = [];
    foreach ($queries as $q) {
        $bySql[$q['sql']] = ($bySql[$q['sql']] ?? 0) + 1;
        $exact[md5($q['sql'].'|'.serialize($q['bindings']))] = true;
    }
    arsort($bySql);
    $top = [];
    foreach ($bySql as $sql => $count) {
        if ($count < 2 || count($top) >= 5) {
            break;
        }
        $top[] = ['count' => $count, 'sql' => mb_strimwidth((string) $sql, 0, 240, '...')];
    }

    return [
        'distinct' => count($bySql),
        'duplicates' => count($queries) - count($bySql),
        'duplicates_exact' => count($queries) - count($exact),
        'top_repeated' => $top,
    ];
}

function perf_build_request(array $entry, string $path, ?array $query, ?array $body, ?string $token, array $ctx): Request
{
    $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'jobboard-perf'];
    if ($token !== null) {
        $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
    }
    $uri = $path;
    if ($query) {
        $uri .= (str_contains($path, '?') ? '&' : '?').http_build_query($query);
    }
    $method = $entry['method'];
    if (isset($entry['files'])) {
        return Request::create($uri, $method, $body ?? [], [], ($entry['files'])($ctx), $server);
    }
    if ($body !== null && $method !== 'GET') {
        $server['CONTENT_TYPE'] = 'application/json';

        return Request::create($uri, $method, [], [], [], $server, json_encode($body, JSON_THROW_ON_ERROR));
    }

    return Request::create($uri, $method, [], [], [], $server);
}

/**
 * One request inside a transaction that is always rolled back.
 *
 * @param  array<string, mixed>  $state  shared listener state: capturing(bool), queries(list)
 * @return array<string, mixed>
 */
function perf_run_once(Kernel $kernel, array &$state, Request $request, ?Closure $setup, bool $explain): array
{
    $db = DB::connection();
    $db->beginTransaction();
    try {
        if ($setup !== null) {
            $setup();
        }
        $state['queries'] = [];
        gc_collect_cycles();
        memory_reset_peak_usage();
        $memBefore = memory_get_usage();
        $state['capturing'] = true;
        $t0 = hrtime(true);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $wallMs = (hrtime(true) - $t0) / 1e6;
        $state['capturing'] = false;
        $peak = memory_get_peak_usage() - $memBefore;

        $content = $response->getContent();
        $queries = $state['queries'];
        $result = [
            'status' => $response->getStatusCode(),
            'body' => is_string($content) ? $content : '',
            'wall_ms' => $wallMs,
            'sql_ms' => array_sum(array_column($queries, 'time')),
            'peak_bytes' => max(0, $peak),
            'queries' => $queries,
        ];
        if ($explain) {
            $result['plans'] = perf_explain($db, $queries);
        }

        return $result;
    } finally {
        $state['capturing'] = false;
        app('auth')->forgetGuards();
        while ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
    }
}

/**
 * EXPLAIN QUERY PLAN for every distinct SQL text (first binding set), listener muted.
 *
 * @return array<string, array{count: int, plan: list<array{depth: int, detail: string}>}>
 */
function perf_explain(Connection $db, array $queries): array
{
    $distinct = [];
    foreach ($queries as $q) {
        $distinct[$q['sql']] ??= ['count' => 0, 'bindings' => $q['bindings']];
        $distinct[$q['sql']]['count']++;
    }
    $plans = [];
    foreach ($distinct as $sql => $info) {
        if (preg_match('/^\s*(select|insert|update|delete|with)\b/i', $sql) !== 1) {
            continue;
        }
        try {
            $rows = $db->select('EXPLAIN QUERY PLAN '.$sql, $db->prepareBindings($info['bindings']));
        } catch (Throwable $e) {
            $plans[$sql] = ['count' => $info['count'], 'plan' => [['depth' => 0, 'detail' => 'EXPLAIN failed: '.$e->getMessage()]]];

            continue;
        }
        $depth = [0 => 0];
        $plan = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $d = ($depth[$row['parent']] ?? 0) + (($row['parent'] ?? 0) === 0 ? 0 : 1);
            $depth[$row['id']] = $d;
            $plan[] = ['depth' => $d, 'detail' => (string) $row['detail']];
        }
        $plans[$sql] = ['count' => $info['count'], 'plan' => $plan];
    }

    return $plans;
}

// ---------------------------------------------------------------------------- environment + boot

$gitBefore = [
    'head' => perf_git($root, ['rev-parse', 'HEAD']),
    'dirty_before' => perf_git($root, ['status', '--short', '--', 'app', 'routes', 'resources', 'database', 'config', 'bootstrap']),
];
$liveDbFile = $root.'/database/database.sqlite';
$liveDbBefore = is_file($liveDbFile) ? sha1_file($liveDbFile) : null;
$storageDirs = ['storage/app', 'storage/framework/views', 'storage/framework/cache', 'storage/framework/sessions', 'storage/logs'];
$storageBefore = perf_snapshot($root, $storageDirs);

$paths = PerfDataset::prepareEnvironment();
$cleaned = false;
$cleanup = static function () use (&$cleaned, $opts, $say, $paths): void {
    if ($cleaned) {
        return;
    }
    $cleaned = true;
    if ($opts['keep-db']) {
        $say('--keep-db: temporary directory kept at '.$paths['dir']);

        return;
    }
    PerfDataset::cleanup();
};
register_shutdown_function($cleanup);

require $root.'/vendor/autoload.php';
/** @var Application $app */
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
PerfDataset::assertIsolated($paths);

// Both application upload disks must be isolated before the first request.
config([
    // Keep repeated endpoint samples within the independent fixture quota.
    'api.rate_limits.anonymous_per_minute' => 100000,
    'api.rate_limits.authenticated_per_minute' => 100000,
    'filesystems.disks.public.root' => $paths['uploads'].'/public',
    'filesystems.disks.local.root' => $paths['uploads'].'/private',
]);
foreach (['public', 'local'] as $disk) {
    Storage::forgetDisk($disk);
    if (! str_starts_with(Storage::disk($disk)->path(''), $paths['uploads'].'/')) {
        throw new RuntimeException("Refusing to benchmark with the unisolated {$disk} disk.");
    }
}
Carbon::setTestNow(Carbon::parse(PerfDataset::FIXED_NOW, 'UTC'));

$say('Building dataset (seed '.PerfDataset::SEED.') ...');
$ctx = PerfDataset::build($paths, $jobScale);
$say('Dataset ready in '.$ctx['build_ms'].' ms: '.$ctx['counts']['users'].' users, '.$ctx['counts']['job_listings'].' jobs, '.$ctx['counts']['applications'].' applications, '.$ctx['counts']['messages'].' messages');

if ($opts['dataset-only']) {
    echo json_encode(['counts' => $ctx['counts'], 'fingerprint' => $ctx['fingerprint'], 'auto_filled' => $ctx['auto_filled'], 'build_ms' => $ctx['build_ms'], 'fixtures' => array_diff_key($ctx, array_flip(['tokens', 'counts', 'fingerprint', 'auto_filled']))], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    $cleanup();
    exit(0);
}

$environment = [
    'php' => PHP_VERSION,
    'sqlite' => DB::selectOne('select sqlite_version() as v')->v,
    'laravel' => $app->version(),
    'os' => php_uname('s').' '.php_uname('r').' '.php_uname('m'),
    'opcache_cli' => (bool) filter_var(ini_get('opcache.enable_cli'), FILTER_VALIDATE_BOOL),
    'jit' => (string) (ini_get('opcache.jit') ?: 'off'),
    'xdebug' => extension_loaded('xdebug'),
    'pcov' => extension_loaded('pcov'),
    'memory_limit' => (string) ini_get('memory_limit'),
    'bcrypt_rounds' => PerfDataset::BCRYPT_ROUNDS,
    'frozen_now' => PerfDataset::FIXED_NOW,
    'app_debug' => (bool) config('app.debug'),
    'pinned_drivers' => ['cache' => 'array', 'session' => 'array', 'mail' => 'array', 'queue' => 'sync', 'log' => 'null'],
];
if ($environment['xdebug']) {
    $say('WARNING: Xdebug is loaded; timings are not representative.');
}

// ---------------------------------------------------------------------------- manifest

$manifest = (require __DIR__.'/endpoints.php')($ctx);
$wanted = $opts['endpoint'] === null ? null : array_filter(array_map('trim', explode(',', (string) $opts['endpoint'])), static fn (string $s): bool => $s !== '');
$selected = [];
$skipped = [];
foreach ($manifest as $entry) {
    foreach (['name', 'method', 'path', 'actor', 'expect'] as $key) {
        if (! array_key_exists($key, $entry)) {
            throw new LogicException('Endpoint entry without "'.$key.'": '.json_encode($entry['name'] ?? $entry));
        }
    }
    $path = $opts['api'] === 'v1' ? ($entry['path_v1'] ?? null) : $entry['path'];
    if ($wanted !== null && ! array_filter($wanted, static fn (string $w): bool => str_contains($entry['name'], $w) || str_contains((string) $path, $w) || str_contains((string) $entry['path'], $w))) {
        continue;
    }
    if ($path === null) {
        $reason = $opts['api'] === 'v1' ? 'no path_v1 yet' : 'no legacy path';
        $skipped[] = ['name' => $entry['name'], 'reason' => $reason];
        $say("SKIP {$entry['name']}: $reason");

        continue;
    }
    $entry['_path'] = $path;
    $selected[] = $entry;
}
if ($selected === []) {
    fwrite(STDERR, "No endpoint matches (--endpoint/--api).\n");
    $cleanup();
    exit(3);
}

// ---------------------------------------------------------------------------- measure

/** @var array{capturing: bool, queries: list<array{sql: string, bindings: array, time: float}>} $state */
$state = ['capturing' => false, 'queries' => []];
DB::listen(static function (QueryExecuted $event) use (&$state): void {
    if ($state['capturing']) {
        $state['queries'][] = ['sql' => $event->sql, 'bindings' => $event->bindings, 'time' => (float) $event->time];
    }
});

$kernel = $app->make(Kernel::class);
$results = [];
$planText = [];
$sanitize = static fn (string $text): string => str_replace([$paths['dir'], $root, sys_get_temp_dir()], ['<tmp>', '<root>', '<tmp>'], $text);

foreach ($selected as $entry) {
    $query = isset($entry['query_v1']) && $opts['api'] === 'v1' ? $entry['query_v1'] : ($entry['query'] ?? null);
    $body = isset($entry['body_v1']) && $opts['api'] === 'v1' ? $entry['body_v1'] : ($entry['body'] ?? null);
    $tokenKey = $entry['token'] ?? $entry['actor'];
    $token = $entry['actor'] === 'guest' ? null : ($ctx['tokens'][$tokenKey] ?? throw new LogicException("No token fixture '{$tokenKey}'."));
    $setup = isset($entry['setup']) ? static fn () => ($entry['setup'])($ctx) : null;

    $timed = [];
    $plans = [];
    for ($i = 0; $i <= $runs; $i++) {
        $request = perf_build_request($entry, $entry['_path'], $query, $body, $token, $ctx);
        $one = perf_run_once($kernel, $state, $request, $setup, $opts['explain'] && $i === 0);
        if ($opts['dump-sql']) {
            fwrite(STDERR, "--- {$entry['name']} run {$i}".($i === 0 ? ' (warmup)' : '').': '.count($one['queries'])." queries\n");
            foreach ($one['queries'] as $n => $q) {
                fwrite(STDERR, sprintf("%3d %6.2fms %s\n", $n + 1, $q['time'], $sanitize($q['sql'])));
            }
        }
        if ($i === 0) {
            $plans = $one['plans'] ?? [];
            $warmupQueries = count($one['queries']);

            continue;
        }
        $timed[] = $one;
    }

    $last = end($timed);
    $counts = array_map(static fn (array $r): int => count($r['queries']), $timed);
    $summary = perf_summarize_queries($last['queries']);
    $statuses = array_unique(array_column($timed, 'status'));
    $status = (int) $last['status'];
    $error = null;
    if ($status >= 500) {
        $json = json_decode($last['body'], true);
        $error = [
            'exception' => is_array($json) ? ($json['exception'] ?? null) : null,
            'message' => $sanitize(mb_strimwidth((string) (is_array($json) ? ($json['message'] ?? '') : substr($last['body'], 0, 200)), 0, 300, '...')),
        ];
    }
    $row = [
        'name' => $entry['name'],
        'method' => $entry['method'],
        'path' => $entry['_path'],
        'actor' => $entry['actor'],
        'write' => (bool) ($entry['write'] ?? false),
        'note' => $entry['note'] ?? null,
        'expect' => $entry['expect'],
        'status' => $status,
        'status_ok' => $status === $entry['expect'] && count($statuses) === 1,
        'error' => $error,
        'queries' => count($last['queries']),
        'queries_stable' => count(array_unique($counts)) === 1,
        'queries_range' => [min($counts), max($counts)],
        'queries_warmup' => $warmupQueries,
        'distinct_statements' => $summary['distinct'],
        'duplicate_statements' => $summary['duplicates'],
        'duplicate_statements_exact' => $summary['duplicates_exact'],
        'top_repeated' => $summary['top_repeated'],
        'sql_ms' => round(perf_median(array_column($timed, 'sql_ms')), 2),
        'wall_ms' => round(perf_median(array_column($timed, 'wall_ms')), 2),
        'latency_ms' => perf_elapsed_percentiles(array_column($timed, 'wall_ms')),
        'wall_ms_min' => round(min(array_column($timed, 'wall_ms')), 2),
        'wall_ms_max' => round(max(array_column($timed, 'wall_ms')), 2),
        'peak_bytes' => (int) perf_median(array_column($timed, 'peak_bytes')),
        'body_bytes' => strlen($last['body']),
        'runs' => $runs,
    ];
    if ($opts['explain']) {
        $scans = 0;
        $temp = 0;
        $lines = ["== {$entry['name']}  {$entry['method']} {$entry['_path']}  ({$row['queries']} queries, {$summary['distinct']} distinct) =="];
        foreach ($plans as $sql => $info) {
            $lines[] = '';
            $lines[] = "-- executed x{$info['count']}";
            $lines[] = $sanitize($sql);
            foreach ($info['plan'] as $p) {
                $lines[] = str_repeat('  ', $p['depth'] + 1).$p['detail'];
                $scans += preg_match('/^SCAN\b/', $p['detail']) === 1 ? 1 : 0;
                $temp += str_contains($p['detail'], 'TEMP B-TREE') ? 1 : 0;
            }
        }
        $row['explain'] = ['full_scans' => $scans, 'temp_btree' => $temp, 'statements_explained' => count($plans)];
        $planText[] = implode("\n", $lines);
    }
    $results[] = $row;

    $flag = ($row['status_ok'] ? '' : '  <-- UNEXPECTED STATUS (expected '.$row['expect'].')').($row['queries_stable'] ? '' : '  <-- query count not stable');
    $say(sprintf('%-30s %3d  q=%-4d dup=%-4d sql=%7.2fms wall=%8.2fms mem=%6.2fMB body=%8dB%s', $row['name'], $status, $row['queries'], $row['duplicate_statements'], $row['sql_ms'], $row['wall_ms'], $row['peak_bytes'] / 1048576, $row['body_bytes'], $flag));
}

// ---------------------------------------------------------------------------- report

$datasetUnchanged = PerfDataset::unchangedSince($ctx);
if (! $datasetUnchanged) {
    $say('WARNING: the dataset changed during the run (a request escaped its rollback); the results are not repeatable.');
}
$liveDbAfter = is_file($liveDbFile) ? sha1_file($liveDbFile) : null;
$storageAfter = perf_snapshot($root, $storageDirs);
$gitBefore['dirty_after'] = perf_git($root, ['status', '--short', '--', 'app', 'routes', 'resources', 'database', 'config', 'bootstrap']);

$report = [
    'schema_version' => 1,
    'label' => $opts['label'],
    'generated_at' => gmdate('c'),
    'api' => $opts['api'] === 'v1' ? 'v1' : 'legacy',
    'runs' => $runs,
    'filter' => $opts['endpoint'],
    'environment' => $environment,
    'git' => [
        'head' => $gitBefore['head'],
        'app_tree_dirty_before' => $gitBefore['dirty_before'] === null ? null : array_values(array_filter(explode("\n", $gitBefore['dirty_before']))),
        'app_tree_dirty_after' => $gitBefore['dirty_after'] === null ? null : array_values(array_filter(explode("\n", $gitBefore['dirty_after']))),
    ],
    'dataset' => [
        'job_scale' => $jobScale,
        'unchanged_after_run' => $datasetUnchanged,
        'seed' => $ctx['seed'],
        'counts' => $ctx['counts'],
        'fingerprint' => $ctx['fingerprint'],
        'auto_filled' => $ctx['auto_filled'],
        'build_ms' => $ctx['build_ms'],
        'fixtures' => [
            'heavy_employer' => ['jobs' => $ctx['employer']['jobs'], 'applications' => $ctx['employer']['applications']],
            'heavy_seeker' => ['applications' => $ctx['seeker']['applications'], 'skills' => $ctx['seeker']['skills']],
            'hot_conversation_messages' => (int) $ctx['conversation']['messages'],
            'hot_job_applications' => (int) $ctx['job']['applications'],
        ],
    ],
    'isolation' => [
        'live_database_sha1_unchanged' => $liveDbBefore === $liveDbAfter,
        'storage_changes' => perf_snapshot_diff($storageBefore, $storageAfter),
    ],
    'endpoints' => $results,
    'skipped' => $skipped,
    'unexpected_status' => array_values(array_map(static fn (array $r): string => "{$r['name']} -> {$r['status']} (expected {$r['expect']})", array_filter($results, static fn (array $r): bool => ! $r['status_ok']))),
    'server_errors' => array_values(array_map(static fn (array $r): array => ['name' => $r['name'], 'status' => $r['status'], 'exception' => $r['error']['exception'], 'message' => $r['error']['message']], array_filter($results, static fn (array $r): bool => $r['status'] >= 500))),
    'totals' => [
        'endpoints' => count($results),
        'queries' => array_sum(array_column($results, 'queries')),
        'sql_ms' => round(array_sum(array_column($results, 'sql_ms')), 2),
        'wall_ms' => round(array_sum(array_column($results, 'wall_ms')), 2),
        'body_bytes' => array_sum(array_column($results, 'body_bytes')),
        'duplicate_statements' => array_sum(array_column($results, 'duplicate_statements')),
    ],
];

$encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$encoded = str_replace([$paths['dir'], $root, sys_get_temp_dir()], ['<tmp>', '<root>', '<tmp>'], $encoded);

$outputWritten = true;
if ($opts['out'] !== null) {
    $out = (string) $opts['out'];
    $abs = preg_match('#^([A-Za-z]:[\\\\/]|/)#', $out) === 1 ? $out : $root.'/'.$out;
    if (! is_dir(dirname($abs)) && ! mkdir(dirname($abs), 0775, true) && ! is_dir(dirname($abs))) {
        fwrite(STDERR, "Cannot create the directory of --out.\n");
        $outputWritten = false;
    } else {
        $outputWritten = file_put_contents($abs, $encoded."\n") === strlen($encoded) + 1;
        if ($outputWritten) {
            $say("Results written to {$out}");
        }
    }
}
if ($opts['explain']) {
    $planFile = $root.'/docs/perf/plans-'.$opts['label'].'.txt';
    if (! is_dir(dirname($planFile))) {
        mkdir(dirname($planFile), 0775, true);
    }
    $header = "EXPLAIN QUERY PLAN of every distinct statement per endpoint\nlabel: {$opts['label']}   api: {$report['api']}   sqlite: {$environment['sqlite']}   dataset fingerprint: {$ctx['fingerprint']['all']}\nSCAN = full table or index scan; SEARCH = indexed lookup; TEMP B-TREE = extra sort / distinct pass.\n";
    $text = $header."\n".implode("\n\n", $planText)."\n";
    file_put_contents($planFile, str_replace([$paths['dir'], $root, sys_get_temp_dir()], ['<tmp>', '<root>', '<tmp>'], $text));
    $say('Plans written to docs/perf/plans-'.$opts['label'].'.txt');
}

$say(sprintf('%d endpoints, %d queries, %d duplicate statements, %d unexpected status, %d server errors; live database %s; storage changes: %d',
    $report['totals']['endpoints'], $report['totals']['queries'], $report['totals']['duplicate_statements'], count($report['unexpected_status']), count($report['server_errors']),
    $report['isolation']['live_database_sha1_unchanged'] ? 'unchanged' : 'CHANGED (the running site may write to it)', count($report['isolation']['storage_changes'])));

$cleanup();
exit($opts['strict'] && (! $outputWritten || $report['unexpected_status'] !== [] || $report['server_errors'] !== []
    || ! $report['isolation']['live_database_sha1_unchanged'] || $report['isolation']['storage_changes'] !== []) ? 1 : 0);
