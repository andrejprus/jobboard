#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Before / after comparison of two tools/perf/measure.php result files (markdown on stdout).
 *
 *   php tools/perf/compare.php tools/perf/baselines/results-before.json tools/perf/baselines/results-after.json
 *   php tools/perf/compare.php tools/perf/baselines/results-before.json      (single run: plain table)
 *
 * Options:
 *   --strict   exit 1 when the dataset fingerprints differ, an endpoint needs more queries,
 *              a status changed or any endpoint is missing on one side
 *
 * Endpoints are paired by "name". Cells read "before -> after (delta)"; the percentage is
 * the change of the median. Wall and SQL times of small endpoints vary by a few tenths of a
 * millisecond between runs: judge them by the query, duplicate and byte columns first.
 */
$args = [];
$strict = false;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if ($arg === '--strict') {
        $strict = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Usage: php tools/perf/compare.php <before.json> [<after.json>] [--strict]\n");
        exit(0);
    } elseif (str_starts_with($arg, '--')) {
        fwrite(STDERR, "Unknown option {$arg}\n");
        exit(2);
    } else {
        $args[] = $arg;
    }
}
if (count($args) < 1 || count($args) > 2) {
    fwrite(STDERR, "Usage: php tools/perf/compare.php <before.json> [<after.json>] [--strict]\n");
    exit(2);
}

function cmp_load(string $file): array
{
    $root = dirname(__DIR__, 2);
    $path = preg_match('#^([A-Za-z]:[\\\\/]|/)#', $file) === 1 ? $file : getcwd().'/'.$file;
    if (! is_file($path) && is_file($root.'/'.$file)) {
        $path = $root.'/'.$file;
    }
    if (! is_file($path)) {
        fwrite(STDERR, "Cannot read {$file}\n");
        exit(2);
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (! is_array($data) || ! isset($data['endpoints'])) {
        fwrite(STDERR, "{$file} is not a measure.php result file\n");
        exit(2);
    }

    return $data;
}

function cmp_num(float|int $n, int $decimals): string
{
    return number_format((float) $n, $decimals, '.', ',');
}

function cmp_cell(float|int $before, float|int $after, int $decimals = 0, bool $percent = false): string
{
    $delta = $after - $before;
    if ($percent) {
        $pct = $before == 0 ? ($after == 0 ? 0.0 : 100.0) : $delta / $before * 100;
        $tail = ($pct > 0 ? '+' : '').number_format($pct, 1).'%';
    } else {
        $tail = ($delta > 0 ? '+' : '').cmp_num($delta, $decimals);
    }

    return cmp_num($before, $decimals).' → '.cmp_num($after, $decimals).' ('.$tail.')';
}

function cmp_mb(int $bytes): float
{
    return $bytes / 1048576;
}

/** @param list<list<string>> $rows */
function cmp_table(array $head, array $rows): string
{
    $out = '| '.implode(' | ', $head)." |\n|".str_repeat(' --- |', count($head))."\n";
    foreach ($rows as $row) {
        $out .= '| '.implode(' | ', $row)." |\n";
    }

    return $out;
}

$before = cmp_load($args[0]);
$notes = [];

if (count($args) === 1) {
    $rows = [];
    $tot = ['queries' => 0, 'dup' => 0, 'sql' => 0.0, 'wall' => 0.0, 'bytes' => 0];
    foreach ($before['endpoints'] as $e) {
        $rows[] = [
            "`{$e['name']}`", (string) $e['status'], (string) $e['queries'], (string) $e['duplicate_statements'], cmp_num($e['sql_ms'], 2),
            cmp_num($e['wall_ms'], 2), cmp_num(cmp_mb($e['peak_bytes']), 2), cmp_num($e['body_bytes'], 0),
        ];
        $tot['queries'] += $e['queries'];
        $tot['dup'] += $e['duplicate_statements'];
        $tot['sql'] += $e['sql_ms'];
        $tot['wall'] += $e['wall_ms'];
        $tot['bytes'] += $e['body_bytes'];
    }
    $rows[] = ['**total**', '', "**{$tot['queries']}**", "**{$tot['dup']}**", '**'.cmp_num($tot['sql'], 2).'**', '**'.cmp_num($tot['wall'], 2).'**', '', '**'.cmp_num($tot['bytes'], 0).'**'];
    echo "## Results: {$before['label']} (api: {$before['api']}, median of {$before['runs']} runs)\n\n";
    echo cmp_table(['Endpoint', 'Status', 'Queries', 'Duplicate stmts', 'SQL ms', 'Wall ms', 'Peak MB', 'Body bytes'], $rows);
    exit(0);
}

$after = cmp_load($args[1]);
$strictFail = false;

if (($before['dataset']['fingerprint']['all'] ?? null) !== ($after['dataset']['fingerprint']['all'] ?? null)) {
    $notes[] = '**WARNING: the dataset fingerprints differ; the runs did not measure the same data, so the numbers are not comparable.**';
    $strictFail = true;
}
if (($before['dataset']['counts'] ?? null) !== ($after['dataset']['counts'] ?? null)) {
    $notes[] = '**WARNING: the dataset row counts differ.**';
    $strictFail = true;
}
foreach (['before' => $before, 'after' => $after] as $side => $run) {
    if (($run['dataset']['unchanged_after_run'] ?? true) === false) {
        $notes[] = "**WARNING: {$side}: the dataset changed during the run (a request escaped its rollback).**";
        $strictFail = true;
    }
    if (($run['isolation']['live_database_sha1_unchanged'] ?? true) === false) {
        $notes[] = "{$side}: database/database.sqlite changed while the harness ran (the live site may have written to it); the harness itself only uses a temporary database.";
    }
    if (! empty($run['environment']['xdebug'])) {
        $notes[] = "{$side}: Xdebug was loaded, timings are inflated.";
    }
}
if (($before['environment']['sqlite'] ?? null) !== ($after['environment']['sqlite'] ?? null) || ($before['environment']['php'] ?? null) !== ($after['environment']['php'] ?? null)) {
    $notes[] = 'PHP or SQLite versions differ between the runs.';
}

$b = array_column($before['endpoints'], null, 'name');
$a = array_column($after['endpoints'], null, 'name');
$rows = [];
$tot = ['bq' => 0, 'aq' => 0, 'bd' => 0, 'ad' => 0, 'bs' => 0.0, 'as' => 0.0, 'bw' => 0.0, 'aw' => 0.0, 'bm' => 0, 'am' => 0, 'bb' => 0, 'ab' => 0];
foreach ($b as $name => $x) {
    if (! isset($a[$name])) {
        $notes[] = "`{$name}` exists only in the before run".(($after['api'] ?? '') === 'v1' ? ' (no path_v1 or filtered out)' : '').'.';
        $strictFail = true;

        continue;
    }
    $y = $a[$name];
    $status = (string) $x['status'] === (string) $y['status'] ? (string) $y['status'] : "{$x['status']} → {$y['status']}";
    if ($x['status'] !== $y['status']) {
        $notes[] = "`{$name}`: status changed {$x['status']} → {$y['status']}.";
        $strictFail = true;
    }
    if ($y['queries'] > $x['queries']) {
        $notes[] = "`{$name}`: needs MORE queries after ({$x['queries']} → {$y['queries']}).";
        $strictFail = true;
    }
    if (! ($y['queries_stable'] ?? true)) {
        $notes[] = "`{$name}`: query count was not stable between the timed runs of the after run.";
    }
    $rows[] = [
        "`{$name}`", $status,
        cmp_cell($x['queries'], $y['queries']), cmp_cell($x['duplicate_statements'], $y['duplicate_statements']),
        cmp_cell($x['sql_ms'], $y['sql_ms'], 2, true), cmp_cell($x['wall_ms'], $y['wall_ms'], 2, true),
        cmp_cell(cmp_mb($x['peak_bytes']), cmp_mb($y['peak_bytes']), 2, true), cmp_cell($x['body_bytes'], $y['body_bytes'], 0, true),
    ];
    $tot['bq'] += $x['queries'];
    $tot['aq'] += $y['queries'];
    $tot['bd'] += $x['duplicate_statements'];
    $tot['ad'] += $y['duplicate_statements'];
    $tot['bs'] += $x['sql_ms'];
    $tot['as'] += $y['sql_ms'];
    $tot['bw'] += $x['wall_ms'];
    $tot['aw'] += $y['wall_ms'];
    $tot['bm'] += $x['peak_bytes'];
    $tot['am'] += $y['peak_bytes'];
    $tot['bb'] += $x['body_bytes'];
    $tot['ab'] += $y['body_bytes'];
}
foreach (array_diff_key($a, $b) as $name => $_) {
    $notes[] = "`{$name}` exists only in the after run.";
    $strictFail = true;
}
$rows[] = [
    '**total**', '', '**'.cmp_cell($tot['bq'], $tot['aq']).'**', '**'.cmp_cell($tot['bd'], $tot['ad']).'**',
    '**'.cmp_cell($tot['bs'], $tot['as'], 2, true).'**', '**'.cmp_cell($tot['bw'], $tot['aw'], 2, true).'**',
    '**'.cmp_cell(cmp_mb($tot['bm']), cmp_mb($tot['am']), 2, true).'**', '**'.cmp_cell($tot['bb'], $tot['ab'], 0, true).'**',
];

echo "## Before / after: {$before['label']} → {$after['label']}\n\n";
echo "- before: api `{$before['api']}`, {$before['runs']} runs, git `".substr((string) ($before['git']['head'] ?? '?'), 0, 10)."`, {$before['generated_at']}\n";
echo "- after: api `{$after['api']}`, {$after['runs']} runs, git `".substr((string) ($after['git']['head'] ?? '?'), 0, 10)."`, {$after['generated_at']}\n";
echo '- dataset fingerprint: '.(($before['dataset']['fingerprint']['all'] ?? 'n/a') === ($after['dataset']['fingerprint']['all'] ?? 'n/b') ? 'identical (`'.substr((string) $before['dataset']['fingerprint']['all'], 0, 12).'`)' : 'DIFFERENT')."\n\n";
echo cmp_table(['Endpoint', 'Status', 'Queries', 'Duplicate stmts', 'SQL ms', 'Wall ms', 'Peak MB', 'Body bytes'], $rows);
if ($notes !== []) {
    echo "\n### Notes\n\n";
    foreach ($notes as $note) {
        echo "- {$note}\n";
    }
}

exit($strict && $strictFail ? 1 : 0);
