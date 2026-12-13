<?php

declare(strict_types=1);

final class BridgeMismatch extends RuntimeException {}

function bridgeRequire(bool $condition, string $issue): void
{
    if (! $condition) {
        throw new BridgeMismatch($issue);
    }
}

/** These are the only high-volume tables in the initial installation. */
function bridgeCatalogs(): array
{
    return ['cities', 'occupation_reference_links', 'occupation_synonyms', 'occupation_terms',
        'icon_entries', 'reference_entries', 'reference_source_records', 'skills'];
}

function mysqlBridgeDispatch(array $input, string &$phase): array
{
    $phase = $input['action'];
    $db = app('db')->connection();
    bridgeRequire($db->getDriverName() === 'mariadb', 'unexpected driver');
    if ($phase === 'refresh-config') {
        return ['complete' => true, 'token' => App\Services\Jobs\RefreshKey::token()];
    }
    if ($phase === 'feeds-probe') {
        $latvia = Illuminate\Support\Facades\Http::acceptJson()->withoutRedirecting()->timeout(25)
            ->get('https://data.gov.lv/dati/api/3/action/datastore_search?resource_id=7f68f6fc-a0f9-4c31-b43c-770e97a06fda&limit=1&sort=_id%20asc');
        $sweden = Illuminate\Support\Facades\Http::accept('application/jsonl')->withoutRedirecting()->timeout(25)
            ->withOptions(['stream' => true, 'read_timeout' => 15])->get('https://jobstream.api.jobtechdev.se/v2/snapshot');
        $stream = $sweden->toPsrResponse()->getBody();
        $line = GuzzleHttp\Psr7\Utils::readLine($stream, 1048576);
        $stream->close();

        return ['complete' => true, 'lv' => $latvia->status(), 'total' => $latvia->json('result.total'),
            'se' => $sweden->status(), 'record' => isset(json_decode($line, true)['headline']), 'curl' => extension_loaded('curl')];
    }
    if ($phase === 'uzt-status' || $phase === 'uzt-sync') {
        $summary = $phase === 'uzt-sync' ? app(App\Actions\Jobs\ImportUztVacancies::class)->handle() : [];
        return [
            'complete' => true,
            'active' => App\Models\Jobs\UztVacancy::query()->available()->count(),
            'linked' => App\Models\Jobs\UztVacancy::query()->available()->whereNotNull('profession_id')->count(),
            'last_success' => Illuminate\Support\Facades\Cache::get('uzt:successful-day'),
            'import' => $summary,
        ];
    }
    if ($phase === 'uzt-probe') {
        $response = Illuminate\Support\Facades\Http::acceptJson()->withoutRedirecting()->timeout(30)
            ->get('https://get.data.gov.lt/datasets/gov/uzt/ldv/Vieta?ar_aktuali_siandien=%221%22&select(darbo_vietos_id,profesijos_pareigybes_pav,darbdavys,darbo_vietos_sav_pav,galioja_iki)&limit(10)');
        $rows = $response->json('_data');
        bridgeRequire($response->ok() && is_array($rows) && $rows !== [] && count($rows) <= 10, 'UŽT probe rejected');
        foreach ($rows as $item) {
            bridgeRequire(is_array($item) && isset($item['darbo_vietos_id'], $item['galioja_iki'])
                && array_key_exists('darbdavys', $item) && array_key_exists('profesijos_pareigybes_pav', $item)
                && array_key_exists('darbo_vietos_sav_pav', $item), 'UŽT schema mismatch');
        }
        return ['complete' => true, 'status' => $response->status(), 'rows' => count($rows)];
    }
    if ($phase === 'demo-plan' || $phase === 'demo-remove') {
        $key = $phase === 'demo-remove' ? ($input['confirmation'] ?? '') : null;
        bridgeRequire($key === null || preg_match('/^[a-f0-9]{64}$/D', $key) === 1, 'invalid confirmation');
        return ['complete' => true, 'summary' => app(App\Actions\Users\RemoveDemoRecords::class)->handle($key)];
    }
    if ($phase === 'review') {
        return reviewReceive($db, $input);
    }
    if ($phase === 'resolve') {
        return reviewResolveMatches($db, $input['source']);
    }
    bridgeRequire($phase === 'verify', 'unknown operation');
    $checks = deploymentMysqlIntegrity($db);
    $checks['conditional_indexes'] = mysqlBridgeCheckIndexes($db);

    return [
        'complete' => true,
        'checks' => $checks,
        'users' => deploymentDataQuery($db, 'users')->count(),
        'jobs' => deploymentDataQuery($db, 'job_listings')->count(),
        'driver' => $db->getDriverName(),
        'reviewed' => reviewAudit(),
        'sqlite_present' => file_exists(database_path('database.sqlite')),
    ];
}
